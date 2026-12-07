<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerVoucherRedemptionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: Order, 2: Order, 3: int}
     */
    private function setupCustomerWithVoucher(
        int $voucherValue = 10000,
        int $targetPrice = 30000,
        string $targetStatus = Order::STATUS_SELESAI,
        bool $expired = false,
    ): array {
        $user = User::factory()->create([
            'role' => User::ROLE_PELANGGAN,
            'firebase_uid' => 'cust-v-'.uniqid(),
        ]);
        $customer = $user->ensureCustomer();
        $service = Service::firstOrCreate(['nama' => 'Cuci'], ['harga' => 20000, 'estimasi_hari' => 3, 'aktif' => true]);
        $status = WorkStatus::firstOrCreate(['nama' => 'Selesai'], ['urutan' => 3]);

        $originOrder = Order::buatDenganNomorUnik($customer, [
            'sumber' => Order::SUMBER_ONLINE,
            'status' => Order::STATUS_SELESAI,
            'tanggal_masuk' => now()->subDays(3),
            'dibuat_oleh' => $user->id,
        ]);
        $originOrder->items()->create([
            'service_id' => $service->id,
            'harga' => 25000,
            'status_id' => $status->id,
            'estimasi_selesai' => now()->subHours(4),
            'tanggal_selesai' => now()->subHours(2),
        ]);

        $voucherId = DB::table('vouchers')->insertGetId([
            'order_id' => $originOrder->id,
            'nilai' => $voucherValue,
            'terbit_pada' => now()->subDay(),
            'berlaku_sampai' => $expired ? now()->subMinute() : now()->addDays(14),
        ]);

        $targetOrder = Order::buatDenganNomorUnik($customer, [
            'sumber' => Order::SUMBER_ONLINE,
            'status' => $targetStatus,
            'tanggal_masuk' => now()->subDay(),
            'dibuat_oleh' => $user->id,
        ]);
        $targetOrder->items()->create([
            'service_id' => $service->id,
            'harga' => $targetPrice,
            'status_id' => $status->id,
        ]);

        return [$user, $originOrder, $targetOrder, $voucherId];
    }

    public function test_customer_can_redeem_own_voucher_on_finished_order(): void
    {
        [$user, $originOrder, $targetOrder, $voucherId] = $this->setupCustomerWithVoucher();

        $this->withoutVite()->actingAsFirebase($user);

        $this->get('/pesanan-saya')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PesananSaya')
                ->has('voucherAktif', 1)
                ->where('voucherAktif.0.id', $voucherId));

        $this->post('/pesanan-saya/voucher', [
            'voucher_id' => $voucherId,
            'order_id' => $targetOrder->id,
        ])
            ->assertRedirect(route('orders.mine'))
            ->assertSessionHas('order_voucher_pesan');

        $this->assertDatabaseHas('vouchers', [
            'id' => $voucherId,
            'dipakai_di_order_id' => $targetOrder->id,
        ]);

        $this->get('/pesanan-saya')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('voucherAktif', 0)
                ->where('pesanan.0.nomor', $targetOrder->nomor_pesanan)
                ->where('pesanan.0.potongan_voucher', 10000)
                ->where('pesanan.0.total_harga', 20000));
    }

    public function test_customer_cannot_redeem_another_customers_voucher_or_order(): void
    {
        [$userA, , $targetOrderA, $voucherIdA] = $this->setupCustomerWithVoucher();
        [$userB, , $targetOrderB, $voucherIdB] = $this->setupCustomerWithVoucher();

        $this->actingAsFirebase($userA)
            ->post('/pesanan-saya/voucher', [
                'voucher_id' => $voucherIdB,
                'order_id' => $targetOrderA->id,
            ])
            ->assertSessionHasErrors('voucher_id');

        $this->actingAsFirebase($userA)
            ->post('/pesanan-saya/voucher', [
                'voucher_id' => $voucherIdA,
                'order_id' => $targetOrderB->id,
            ])
            ->assertSessionHasErrors('order_id');

        $this->assertDatabaseHas('vouchers', ['id' => $voucherIdA, 'dipakai_di_order_id' => null]);
        $this->assertDatabaseHas('vouchers', ['id' => $voucherIdB, 'dipakai_di_order_id' => null]);
    }

    public function test_rejects_ineligible_order_or_expired_voucher(): void
    {
        [$userInProgress, $originOrder, $inProgressOrder, $voucherId] = $this->setupCustomerWithVoucher(
            targetStatus: Order::STATUS_DIPROSES,
        );

        $this->actingAsFirebase($userInProgress);

        // Same order as origin
        $this->post('/pesanan-saya/voucher', [
            'voucher_id' => $voucherId,
            'order_id' => $originOrder->id,
        ])->assertSessionHasErrors('order_id');

        // Not finished yet
        $this->post('/pesanan-saya/voucher', [
            'voucher_id' => $voucherId,
            'order_id' => $inProgressOrder->id,
        ])->assertSessionHasErrors('order_id');

        // Order total smaller than voucher value
        [$userSmall, , $smallOrder, $bigVoucherId] = $this->setupCustomerWithVoucher(
            voucherValue: 40000,
            targetPrice: 20000,
        );
        $this->actingAsFirebase($userSmall)
            ->post('/pesanan-saya/voucher', [
                'voucher_id' => $bigVoucherId,
                'order_id' => $smallOrder->id,
            ])
            ->assertSessionHasErrors('order_id');

        // Expired voucher
        [$userExpired, , $targetExpired, $expiredVoucherId] = $this->setupCustomerWithVoucher(
            expired: true,
        );
        $this->actingAsFirebase($userExpired)
            ->post('/pesanan-saya/voucher', [
                'voucher_id' => $expiredVoucherId,
                'order_id' => $targetExpired->id,
            ])
            ->assertSessionHasErrors('voucher_id');
    }

    public function test_staff_cannot_use_customer_voucher_endpoint(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'firebase_uid' => 'staff-no-cust-voucher',
        ]);

        $this->actingAsFirebase($admin)
            ->post('/pesanan-saya/voucher', ['voucher_id' => 1, 'order_id' => 1])
            ->assertForbidden();
    }

    public function test_customer_can_redeem_voucher_while_order_is_diantar_but_not_after_delivery_completes(): void
    {
        [$user, , $targetOrder, $voucherId] = $this->setupCustomerWithVoucher(
            targetStatus: Order::STATUS_DIANTAR,
        );
        $targetOrder->update([
            'metode_serah_terima' => 'antar',
            'diantar_pada' => null,
        ]);

        $this->withoutVite()->actingAsFirebase($user);

        $this->get('/pesanan-saya')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pesanan.0.nomor', $targetOrder->nomor_pesanan)
                ->where('pesanan.0.status', Order::STATUS_DIANTAR)
                ->where('pesanan.0.bisa_pakai_voucher', true));

        $this->post('/pesanan-saya/voucher', [
            'voucher_id' => $voucherId,
            'order_id' => $targetOrder->id,
        ])
            ->assertRedirect(route('orders.mine'))
            ->assertSessionHas('order_voucher_pesan');

        $this->assertDatabaseHas('vouchers', [
            'id' => $voucherId,
            'dipakai_di_order_id' => $targetOrder->id,
        ]);

        [$userDelivered, , $deliveredOrder, $deliveredVoucherId] = $this->setupCustomerWithVoucher(
            targetStatus: Order::STATUS_SELESAI,
        );
        $deliveredOrder->update([
            'metode_serah_terima' => 'antar',
            'diantar_pada' => now(),
        ]);

        $this->actingAsFirebase($userDelivered)
            ->post('/pesanan-saya/voucher', [
                'voucher_id' => $deliveredVoucherId,
                'order_id' => $deliveredOrder->id,
            ])
            ->assertSessionHasErrors('order_id');

        $this->assertDatabaseHas('vouchers', [
            'id' => $deliveredVoucherId,
            'dipakai_di_order_id' => null,
        ]);
    }
}
