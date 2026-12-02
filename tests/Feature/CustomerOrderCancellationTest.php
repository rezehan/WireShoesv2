<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerOrderCancellationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: Order}
     */
    private function createCustomerOrder(
        string $status = Order::STATUS_DIPESAN,
        bool $verified = true,
        bool $accepted = false,
    ): array {
        $factory = $verified ? User::factory() : User::factory()->unverified();
        $user = $factory->create([
            'role' => User::ROLE_PELANGGAN,
            'firebase_uid' => 'cust-cancel-'.uniqid(),
        ]);
        $customer = $user->ensureCustomer();
        $service = Service::firstOrCreate(
            ['nama' => 'Cuci'],
            ['harga' => 20000, 'estimasi_hari' => 3, 'aktif' => true],
        );
        $workStatus = WorkStatus::firstOrCreate(['nama' => ucfirst($status)], ['urutan' => 1]);

        $order = Order::buatDenganNomorUnik($customer, [
            'sumber' => Order::SUMBER_ONLINE,
            'status' => $status,
            'tanggal_masuk' => now(),
            'diterima_pada' => $accepted ? now() : null,
            'dibuat_oleh' => $user->id,
        ]);
        $order->items()->create([
            'service_id' => $service->id,
            'harga' => 20000,
            'status_id' => $workStatus->id,
        ]);

        return [$user, $order];
    }

    public function test_customer_can_cancel_own_pending_order(): void
    {
        [$user, $order] = $this->createCustomerOrder();
        $item = $order->items()->sole();

        $this->withoutVite()->actingAsFirebase($user);

        $this->get('/pesanan-saya')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PesananSaya')
                ->where('pesanan.0.id', $order->id)
                ->where('pesanan.0.status', Order::STATUS_DIPESAN)
                ->where('pesanan.0.bisa_dibatalkan', true));

        $this->post(route('orders.cancel', $order))
            ->assertRedirect(route('orders.mine'))
            ->assertSessionHas('order_pesan');

        $order->refresh();
        $item->refresh();
        $statusDibatalkan = WorkStatus::where('nama', 'Dibatalkan')->first();

        $this->assertNotNull($statusDibatalkan);
        $this->assertSame(Order::STATUS_DIBATALKAN, $order->status);
        $this->assertSame($statusDibatalkan->id, $item->status_id);
        $this->assertDatabaseHas('order_item_status_logs', [
            'order_item_id' => $item->id,
            'status_id' => $statusDibatalkan->id,
            'dicatat_oleh' => $user->id,
        ]);

        $this->get('/pesanan-saya')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pesanan.0.status', Order::STATUS_DIBATALKAN)
                ->where('pesanan.0.bisa_dibatalkan', false));
    }

    public function test_customer_cannot_cancel_order_once_accepted_or_in_other_statuses(): void
    {
        $cases = [
            [Order::STATUS_DIPROSES, true],
            [Order::STATUS_DIANTAR, true],
            [Order::STATUS_SELESAI, true],
            [Order::STATUS_DIBATALKAN, false],
            [Order::STATUS_DIPESAN, true],
        ];

        foreach ($cases as [$status, $accepted]) {
            [$user, $order] = $this->createCustomerOrder(status: $status, accepted: $accepted);

            $this->actingAsFirebase($user)
                ->post(route('orders.cancel', $order))
                ->assertSessionHasErrors('cancel_order_id');

            $this->assertSame($status, $order->fresh()->status);
        }
    }

    public function test_customer_cannot_cancel_another_customers_order(): void
    {
        [$userA] = $this->createCustomerOrder();
        [, $orderB] = $this->createCustomerOrder();

        $this->actingAsFirebase($userA)
            ->post(route('orders.cancel', $orderB))
            ->assertForbidden();

        $this->assertSame(Order::STATUS_DIPESAN, $orderB->fresh()->status);
    }

    public function test_staff_and_unverified_customer_cannot_cancel_via_customer_endpoint(): void
    {
        [, $order] = $this->createCustomerOrder();

        foreach ([User::ROLE_KASIR, User::ROLE_ADMIN] as $role) {
            $staff = User::factory()->create([
                'role' => $role,
                'firebase_uid' => 'staff-cancel-'.$role,
            ]);

            $this->actingAsFirebase($staff)
                ->post(route('orders.cancel', $order))
                ->assertForbidden();
        }

        [$unverifiedUser, $unverifiedOrder] = $this->createCustomerOrder(verified: false);

        $this->actingAsFirebase($unverifiedUser)
            ->post(route('orders.cancel', $unverifiedOrder))
            ->assertRedirect('/verify-email');

        $this->assertSame(Order::STATUS_DIPESAN, $order->fresh()->status);
        $this->assertSame(Order::STATUS_DIPESAN, $unverifiedOrder->fresh()->status);
    }
}
