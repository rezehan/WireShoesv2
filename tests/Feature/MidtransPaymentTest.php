<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    private function configureMidtrans(string $serverKey = 'SB-Mid-server-test-key', string $clientKey = 'SB-Mid-client-test-key'): void
    {
        config([
            'services.midtrans.merchant_id' => 'G000000000',
            'services.midtrans.server_key' => $serverKey,
            'services.midtrans.client_key' => $clientKey,
            'services.midtrans.is_production' => false,
        ]);
    }

    /**
     * @return array{0: User, 1: Order}
     */
    private function createPayableCustomerOrder(
        string $status = Order::STATUS_DIPROSES,
        int $price = 45000,
    ): array {
        $user = User::factory()->create([
            'role' => User::ROLE_PELANGGAN,
            'firebase_uid' => 'cust-pay-'.uniqid(),
        ]);
        $customer = $user->ensureCustomer();
        $service = Service::firstOrCreate(['nama' => 'Reparasi'], ['harga' => 35000, 'estimasi_hari' => 5, 'aktif' => true]);
        $workStatus = WorkStatus::firstOrCreate(['nama' => 'Diproses'], ['urutan' => 2]);

        $order = Order::buatDenganNomorUnik($customer, [
            'sumber' => Order::SUMBER_ONLINE,
            'status' => $status,
            'metode_serah_terima' => 'ambil',
            'tanggal_masuk' => now()->subDay(),
            'diterima_pada' => $status === Order::STATUS_DIPESAN ? null : now()->subHours(12),
            'dibuat_oleh' => $user->id,
        ]);

        $shoe = $order->shoes()->create([
            'urutan' => 1,
            'label_sepatu' => 'Nike Dunk Low',
        ]);

        $order->items()->create([
            'order_shoe_id' => $shoe->id,
            'service_id' => $service->id,
            'harga' => $price,
            'status_id' => $workStatus->id,
            'status_pengerjaan' => $status === Order::STATUS_SELESAI
                ? OrderItem::STATUS_SELESAI
                : OrderItem::STATUS_DIKERJAKAN,
        ]);

        return [$user, $order];
    }

    public function test_customer_can_create_and_reuse_midtrans_snap_token_with_voucher_deduction(): void
    {
        $this->configureMidtrans();
        Http::preventStrayRequests();

        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::sequence()
                ->push([
                    'token' => 'snap-token-first',
                    'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/first',
                ], 201)
                ->push([
                    'token' => 'snap-token-updated',
                    'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/updated',
                ], 201),
        ]);

        [$user, $order] = $this->createPayableCustomerOrder(Order::STATUS_SELESAI, 50000);

        $this->actingAsFirebase($user)
            ->postJson(route('orders.pay', $order->id))
            ->assertOk()
            ->assertJson([
                'snap_token' => 'snap-token-first',
                'gross_amount' => 50000,
            ]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status_pembayaran' => Order::BAYAR_MENUNGGU,
        ]);

        // Second request with the same amount reuses the active pending Snap token without calling Midtrans.
        $this->postJson(route('orders.pay', $order->id))
            ->assertOk()
            ->assertJson([
                'snap_token' => 'snap-token-first',
                'gross_amount' => 50000,
            ]);

        Http::assertSentCount(1);

        // Apply a compensation voucher to reduce payable amount and regenerate a fresh Snap token.
        $originOrder = Order::buatDenganNomorUnik($user->ensureCustomer(), [
            'sumber' => Order::SUMBER_ONLINE,
            'status' => Order::STATUS_SELESAI,
            'tanggal_masuk' => now()->subDays(5),
            'dibuat_oleh' => $user->id,
        ]);

        $voucherId = DB::table('vouchers')->insertGetId([
            'order_id' => $originOrder->id,
            'nilai' => 10000,
            'terbit_pada' => now()->subDays(2),
            'berlaku_sampai' => now()->addDays(10),
        ]);

        $this->post('/pesanan-saya/voucher', [
            'voucher_id' => $voucherId,
            'order_id' => $order->id,
        ])->assertRedirect(route('orders.mine'));

        $this->postJson(route('orders.pay', $order->id))
            ->assertOk()
            ->assertJson([
                'snap_token' => 'snap-token-updated',
                'gross_amount' => 40000,
            ]);

        Http::assertSentCount(2);
        Http::assertSent(function (HttpClientRequest $request): bool {
            $data = $request->data();

            return ($data['transaction_details']['gross_amount'] ?? null) === 40000
                && collect($data['item_details'] ?? [])->sum('price') === 40000;
        });

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'snap_token' => 'snap-token-first',
            'status' => Payment::STATUS_CANCELLED,
        ]);

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'snap_token' => 'snap-token-updated',
            'gross_amount' => 40000,
            'status' => Payment::STATUS_PENDING,
        ]);
    }

    public function test_payment_creation_blocks_unaccepted_cancelled_and_other_customers_orders(): void
    {
        $this->configureMidtrans();
        Http::preventStrayRequests();

        [$customerA, $pendingOrder] = $this->createPayableCustomerOrder(Order::STATUS_DIPESAN, 35000);
        [, $cancelledOrder] = $this->createPayableCustomerOrder(Order::STATUS_DIBATALKAN, 35000);

        $otherCustomer = User::factory()->create([
            'role' => User::ROLE_PELANGGAN,
            'firebase_uid' => 'cust-other-pay',
        ]);

        $kasir = User::factory()->create([
            'role' => User::ROLE_KASIR,
            'firebase_uid' => 'kasir-pay-1',
        ]);

        $this->actingAsFirebase($customerA)
            ->postJson(route('orders.pay', $pendingOrder->id))
            ->assertStatus(422);

        $this->actingAsFirebase($otherCustomer)
            ->postJson(route('orders.pay', $cancelledOrder->id))
            ->assertStatus(403);

        $this->actingAsFirebase($kasir)
            ->postJson(route('orders.pay', $pendingOrder->id))
            ->assertStatus(403);
    }

    public function test_midtrans_webhook_verifies_signature_updates_status_and_is_idempotent(): void
    {
        $serverKey = 'SB-Mid-server-webhook-secret';
        $this->configureMidtrans($serverKey);

        [, $order] = $this->createPayableCustomerOrder(Order::STATUS_DIPROSES, 45000);

        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => Payment::GATEWAY_MIDTRANS,
            'gateway_order_id' => 'WS-'.$order->nomor_pesanan.'-TEST01',
            'snap_token' => 'snap-token-webhook',
            'gross_amount' => 45000,
            'status' => Payment::STATUS_PENDING,
        ]);

        // Reject invalid signature
        $this->postJson(route('webhooks.midtrans'), [
            'order_id' => $payment->gateway_order_id,
            'status_code' => '200',
            'gross_amount' => '45000.00',
            'signature_key' => 'invalid-signature',
            'transaction_status' => 'settlement',
        ])->assertStatus(403);

        // Reject amount mismatch even with matching signature
        $tamperedSig = hash('sha512', $payment->gateway_order_id.'2001000.00'.$serverKey);
        $this->postJson(route('webhooks.midtrans'), [
            'order_id' => $payment->gateway_order_id,
            'status_code' => '200',
            'gross_amount' => '1000.00',
            'signature_key' => $tamperedSig,
            'transaction_status' => 'settlement',
        ])->assertStatus(422);

        // Accept valid settlement signature
        $validSig = hash('sha512', $payment->gateway_order_id.'20045000.00'.$serverKey);
        $this->postJson(route('webhooks.midtrans'), [
            'order_id' => $payment->gateway_order_id,
            'status_code' => '200',
            'gross_amount' => '45000.00',
            'signature_key' => $validSig,
            'transaction_status' => 'settlement',
            'transaction_id' => 'midtrans-tx-123',
            'payment_type' => 'qris',
            'fraud_status' => 'accept',
        ])->assertOk()->assertJson(['status' => Payment::STATUS_PAID]);

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => Payment::STATUS_PAID,
            'transaction_id' => 'midtrans-tx-123',
            'payment_type' => 'qris',
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status_pembayaran' => Order::BAYAR_LUNAS,
            'metode_pembayaran' => 'qris',
        ]);

        // Late expire webhook must never downgrade an already paid order
        $expireSig = hash('sha512', $payment->gateway_order_id.'20245000.00'.$serverKey);
        $this->postJson(route('webhooks.midtrans'), [
            'order_id' => $payment->gateway_order_id,
            'status_code' => '202',
            'gross_amount' => '45000.00',
            'signature_key' => $expireSig,
            'transaction_status' => 'expire',
        ])->assertOk()->assertJson(['status' => Payment::STATUS_PAID]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status_pembayaran' => Order::BAYAR_LUNAS,
        ]);
    }

    public function test_customer_can_sync_midtrans_status_manually(): void
    {
        $this->configureMidtrans();
        Http::preventStrayRequests();

        [$user, $order] = $this->createPayableCustomerOrder(Order::STATUS_DIPROSES, 45000);
        $gatewayOrderId = 'WS-'.$order->nomor_pesanan.'-SYNC01';

        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => Payment::GATEWAY_MIDTRANS,
            'gateway_order_id' => $gatewayOrderId,
            'snap_token' => 'snap-sync-token',
            'gross_amount' => 45000,
            'status' => Payment::STATUS_PENDING,
        ]);

        $order->update(['status_pembayaran' => Order::BAYAR_MENUNGGU]);

        Http::fake([
            "api.sandbox.midtrans.com/v2/{$gatewayOrderId}/status" => Http::response([
                'status_code' => '200',
                'transaction_id' => 'tx-sync-999',
                'transaction_status' => 'settlement',
                'payment_type' => 'gopay',
                'fraud_status' => 'accept',
            ]),
        ]);

        $this->actingAsFirebase($user)
            ->postJson(route('orders.pay.sync', $order->id))
            ->assertOk()
            ->assertJson([
                'status_pembayaran' => Order::BAYAR_LUNAS,
                'payment_status' => Payment::STATUS_PAID,
            ]);

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => Payment::STATUS_PAID,
            'payment_type' => 'gopay',
        ]);
    }

    public function test_kasir_can_confirm_cash_payment_and_paid_order_cannot_redeem_voucher(): void
    {
        $this->configureMidtrans();

        [$customerUser, $order] = $this->createPayableCustomerOrder(Order::STATUS_SELESAI, 50000);

        $pendingGateway = Payment::create([
            'order_id' => $order->id,
            'gateway' => Payment::GATEWAY_MIDTRANS,
            'gateway_order_id' => 'WS-'.$order->nomor_pesanan.'-PEND01',
            'snap_token' => 'snap-pend',
            'gross_amount' => 50000,
            'status' => Payment::STATUS_PENDING,
        ]);

        $kasir = User::factory()->create([
            'role' => User::ROLE_KASIR,
            'firebase_uid' => 'kasir-cash-1',
        ]);

        $this->withoutVite()
            ->actingAsFirebase($kasir)
            ->post(route('staff.pesanan.pembayaran.tunai'), [
                'order_id' => $order->id,
            ])
            ->assertRedirect(route('staff.pesanan', ['id' => $order->id]))
            ->assertSessionHas('dashboard_pesan');

        $this->assertDatabaseHas('payments', [
            'id' => $pendingGateway->id,
            'status' => Payment::STATUS_CANCELLED,
        ]);

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'gateway' => Payment::GATEWAY_TUNAI,
            'gross_amount' => 50000,
            'status' => Payment::STATUS_PAID,
            'dicatat_oleh' => $kasir->id,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status_pembayaran' => Order::BAYAR_LUNAS,
            'metode_pembayaran' => 'tunai',
            'dibayar_oleh' => $kasir->id,
        ]);

        // Staff detail page exposes payment info & history
        $this->get(route('staff.pesanan', ['id' => $order->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orderInfo.status_pembayaran', Order::BAYAR_LUNAS)
                ->where('orderInfo.bisa_konfirmasi_tunai', false)
                ->has('payments', 2));

        // Paid orders cannot redeem vouchers afterward
        $originOrder = Order::buatDenganNomorUnik($customerUser->ensureCustomer(), [
            'sumber' => Order::SUMBER_ONLINE,
            'status' => Order::STATUS_SELESAI,
            'tanggal_masuk' => now()->subDays(5),
            'dibuat_oleh' => $customerUser->id,
        ]);

        $voucherId = DB::table('vouchers')->insertGetId([
            'order_id' => $originOrder->id,
            'nilai' => 10000,
            'terbit_pada' => now()->subDays(2),
            'berlaku_sampai' => now()->addDays(10),
        ]);

        $this->actingAsFirebase($customerUser)
            ->post('/pesanan-saya/voucher', [
                'voucher_id' => $voucherId,
                'order_id' => $order->id,
            ])
            ->assertSessionHasErrors('order_id');
    }
}
