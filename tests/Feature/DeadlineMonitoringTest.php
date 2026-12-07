<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkStatus;
use Carbon\CarbonImmutable;
use Database\Seeders\BranchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DeadlineMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private function createOrderWithDeadline(
        Customer $customer,
        Service $service,
        WorkStatus $status,
        Branch $branch,
        CarbonImmutable $estimasiWita,
        string $posisiBarang,
        int $creatorId,
    ): Order {
        $order = Order::buatDenganNomorUnik($customer, [
            'branch_id' => $branch->id,
            'posisi_barang' => $posisiBarang,
            'sumber' => Order::SUMBER_TOKO,
            'status' => Order::STATUS_DIPROSES,
            'tanggal_masuk' => now()->subDay(),
            'diterima_pada' => now()->subDay(),
            'dibuat_oleh' => $creatorId,
        ]);

        $order->items()->create([
            'service_id' => $service->id,
            'harga' => $service->harga,
            'status_id' => $status->id,
            'status_pengerjaan' => OrderItem::STATUS_DIKERJAKAN,
            'estimasi_selesai' => $estimasiWita->setTimezone(config('app.timezone')),
        ]);

        return $order;
    }

    public function test_summary_and_order_filters_classify_wita_deadlines_and_sort_nearest_first(): void
    {
        $this->seed(BranchSeeder::class);
        $cabang = Branch::cabang()->firstOrFail();

        $kasir = User::factory()->create([
            'role' => User::ROLE_KASIR,
            'firebase_uid' => 'kasir-deadline-1',
            'branch_id' => $cabang->id,
        ]);
        $service = Service::create(['nama' => 'Cuci', 'harga' => 20000, 'estimasi_hari' => 2, 'aktif' => true]);
        $workStatus = WorkStatus::create(['nama' => 'Dikerjakan', 'urutan' => 2]);
        $customer = Customer::create([
            'kode_unik' => 'CSTDLINE1',
            'nama' => 'Tari',
            'no_telepon' => '08123456799',
        ]);

        $nowWita = CarbonImmutable::now('Asia/Makassar');

        $orderLewat = $this->createOrderWithDeadline(
            $customer,
            $service,
            $workStatus,
            $cabang,
            $nowWita->subHours(2),
            Order::POSISI_DI_PUSAT,
            $kasir->id,
        );
        $orderMepetPusat = $this->createOrderWithDeadline(
            $customer,
            $service,
            $workStatus,
            $cabang,
            $nowWita->addHours(3),
            Order::POSISI_DI_PUSAT,
            $kasir->id,
        );
        $orderAmanSiapCabang = $this->createOrderWithDeadline(
            $customer,
            $service,
            $workStatus,
            $cabang,
            $nowWita->addHours(18),
            Order::POSISI_DI_CABANG_SIAP,
            $kasir->id,
        );

        $this->withoutVite()->actingAsFirebase($kasir);

        // Summary cards
        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('cards.Pesanan belum selesai', 3)
                ->where('cards.Pesanan aktif lewat estimasi', 1)
                ->where('cards.Pesanan mendekati deadline', 1)
                ->where('cards.Pesanan mepet deadline di pusat', 2));

        // Default active tab sorted by Deadline Terdekat (Lewat -> Mepet -> Aman)
        $this->get('/pesanan?tab=aktif')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('urut', 'deadline_terdekat')
                ->has('baris', 3)
                ->where('baris.0.nilai.0', $orderLewat->nomor_pesanan)
                ->where('baris.0.nilai.7', 'Lewat Deadline')
                ->where('baris.1.nilai.0', $orderMepetPusat->nomor_pesanan)
                ->where('baris.1.nilai.7', 'Mendekati Deadline')
                ->where('baris.2.nilai.0', $orderAmanSiapCabang->nomor_pesanan)
                ->where('baris.2.nilai.7', 'Aman'));

        // Quick filter: mendekati_deadline
        $this->get('/pesanan?tab=aktif&filter_cepat=mendekati_deadline')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('baris', 1)
                ->where('baris.0.nilai.0', $orderMepetPusat->nomor_pesanan));

        // Quick filter: lewat_deadline
        $this->get('/pesanan?tab=aktif&filter_cepat=lewat_deadline')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('baris', 1)
                ->where('baris.0.nilai.0', $orderLewat->nomor_pesanan));

        // Quick filter: belum_tiba_cabang
        $this->get('/pesanan?tab=aktif&filter_cepat=belum_tiba_cabang')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('baris', 2)
                ->where('baris.0.nilai.0', $orderLewat->nomor_pesanan)
                ->where('baris.1.nilai.0', $orderMepetPusat->nomor_pesanan));
    }
}
