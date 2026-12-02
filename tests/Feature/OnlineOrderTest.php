<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OnlineOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_services_page_reflects_only_active_services_including_admin_additions(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_PELANGGAN,
            'firebase_uid' => 'cust-srv-1',
        ]);

        $activeBase = Service::create([
            'nama' => 'Cuci',
            'harga' => 20000,
            'estimasi_hari' => 3,
            'aktif' => true,
        ]);
        $activeCustom = Service::create([
            'nama' => 'Deep Clean',
            'harga' => 45000,
            'estimasi_hari' => 4,
            'aktif' => true,
        ]);
        $inactive = Service::create([
            'nama' => 'Reparasi',
            'harga' => 35000,
            'estimasi_hari' => 5,
            'aktif' => false,
        ]);

        $this->withoutVite()->actingAsFirebase($customer);

        $this->get('/layanan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('LayananView')
                ->has('services', 2)
                ->where('services.0.id', $activeBase->id)
                ->where('services.1.id', $activeCustom->id));

        $this->post('/layanan/pesanan', [
            'nama' => 'Pelanggan',
            'alamat' => 'Jl. Mawar 2',
            'no_telepon' => '08123456789',
            'service_id' => $inactive->id,
            'metode_serah_terima' => 'ambil',
        ])->assertSessionHasErrors('service_id');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_customer_can_place_order_by_service_id_when_work_statuses_is_initially_empty(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_PELANGGAN,
            'firebase_uid' => 'cust-srv-2',
        ]);

        $service = Service::create([
            'nama' => 'Deep Clean',
            'harga' => 45000,
            'estimasi_hari' => 4,
            'aktif' => true,
        ]);

        $this->assertDatabaseCount('work_statuses', 0);

        $this->actingAsFirebase($customer)
            ->post('/layanan/pesanan', [
                'nama' => 'Pelanggan',
                'alamat' => 'Jl. Mawar 3',
                'no_telepon' => '08123456789',
                'service_id' => $service->id,
                'metode_serah_terima' => 'antar',
                'catatan' => 'Sepatu putih',
            ])
            ->assertRedirect('/layanan');

        $order = Order::with('items')->sole();
        $this->assertSame(Order::SUMBER_ONLINE, $order->sumber);
        $this->assertSame(Order::STATUS_DIPESAN, $order->status);
        $this->assertSame('antar', $order->metode_serah_terima);
        $this->assertSame('45000.00', $order->items->sole()->harga);
        $this->assertSame(1, WorkStatus::where('nama', 'Dipesan')->count());
    }

    public function test_customer_must_choose_valid_handover_method_when_placing_order(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_PELANGGAN,
            'firebase_uid' => 'cust-srv-3',
        ]);

        $service = Service::create([
            'nama' => 'Cuci',
            'harga' => 20000,
            'estimasi_hari' => 3,
            'aktif' => true,
        ]);

        $this->actingAsFirebase($customer);

        $this->post('/layanan/pesanan', [
            'nama' => 'Pelanggan',
            'alamat' => 'Jl. Mawar 4',
            'no_telepon' => '08123456789',
            'service_id' => $service->id,
        ])->assertSessionHasErrors('metode_serah_terima');

        $this->post('/layanan/pesanan', [
            'nama' => 'Pelanggan',
            'alamat' => 'Jl. Mawar 4',
            'no_telepon' => '08123456789',
            'service_id' => $service->id,
            'metode_serah_terima' => 'invalid',
        ])->assertSessionHasErrors('metode_serah_terima');

        $this->assertDatabaseCount('orders', 0);

        $this->post('/layanan/pesanan', [
            'nama' => 'Pelanggan',
            'alamat' => 'Jl. Mawar 4',
            'no_telepon' => '08123456789',
            'service_id' => $service->id,
            'metode_serah_terima' => 'ambil',
        ])->assertRedirect('/layanan');

        $order = Order::sole();
        $this->assertSame('ambil', $order->metode_serah_terima);
    }
}
