<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BranchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BranchLogisticsAndQcGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_seeder_creates_pusat_pettarani_and_sample_branches(): void
    {
        $this->seed(BranchSeeder::class);

        $this->assertDatabaseHas('branches', [
            'kode' => 'PUSAT-PTR',
            'nama' => 'Cabang Pettarani',
            'alamat' => 'Jl. Pettarani 2',
            'is_pusat' => true,
        ]);
        $this->assertDatabaseHas('branches', [
            'kode' => 'CBG-MLK',
            'nama' => 'Cabang Mallengkeri',
            'alamat' => 'Jl. Mallengkeri Raya',
            'is_pusat' => false,
        ]);
        $this->assertSame(2, Branch::count());
        $this->assertSame(1, Branch::cabang()->count());
    }

    public function test_qc_guard_blocks_shipping_or_completing_while_any_treatment_is_unfinished(): void
    {
        $this->seed(BranchSeeder::class);
        $cabang = Branch::cabang()->firstOrFail();

        $kasir = User::factory()->create([
            'role' => User::ROLE_KASIR,
            'firebase_uid' => 'kasir-qc-1',
            'branch_id' => $cabang->id,
        ]);
        $kurirId = DB::table('staff_members')->insertGetId(['nama' => 'Kurir Andi', 'jabatan' => 'kurir']);

        $whitening = Service::create(['nama' => 'Whitening', 'harga' => 30000, 'estimasi_hari' => 2, 'aktif' => true]);
        $repaint = Service::create(['nama' => 'Repaint', 'harga' => 60000, 'estimasi_hari' => 4, 'aktif' => true]);

        $this->withoutVite()->actingAsFirebase($kasir);

        $this->post('/dashboard/pesanan-toko', [
            'nama' => 'Dewi',
            'no_telepon' => '08123456710',
            'branch_id' => $cabang->id,
            'sepatu' => [
                [
                    'label_sepatu' => 'Converse 70s',
                    'service_ids' => [$whitening->id, $repaint->id],
                ],
            ],
        ])->assertRedirect();

        $order = Order::with('items')->sole();
        [$itemWhitening, $itemRepaint] = $order->items->all();

        // Accept order
        $this->post('/dashboard/pesanan', [
            'id' => $order->id,
            'status' => Order::STATUS_DIPROSES,
            'estimasi_selesai' => CarbonImmutable::now('Asia/Makassar')->addDays(2)->format('Y-m-d\TH:i'),
            'harga_item_'.$itemWhitening->id => 30000,
            'harga_item_'.$itemRepaint->id => 60000,
        ])->assertRedirect();

        // Move item from cabang -> menuju_pusat -> di_pusat
        $this->post('/dashboard/pesanan/posisi', [
            'order_id' => $order->id,
            'posisi_barang' => Order::POSISI_MENUJU_PUSAT,
            'kurir_id' => $kurirId,
            'catatan' => 'Dijemput dari cabang',
        ])->assertRedirect();

        $this->post('/dashboard/pesanan/posisi', [
            'order_id' => $order->id,
            'posisi_barang' => Order::POSISI_DI_PUSAT,
            'catatan' => 'Diterima workshop Pettarani',
        ])->assertRedirect();

        $this->assertSame(Order::POSISI_DI_PUSAT, $order->fresh()->posisi_barang);

        // Complete ONLY whitening, leave repaint unfinished
        $this->post('/dashboard/pesanan/item-status', [
            'order_item_id' => $itemWhitening->id,
            'status_pengerjaan' => OrderItem::STATUS_SELESAI,
        ])->assertRedirect();

        // QC Guard must block moving to menuju_cabang and name the unfinished treatment
        $guardResponse = $this->post('/dashboard/pesanan/posisi', [
            'order_id' => $order->id,
            'posisi_barang' => Order::POSISI_MENUJU_CABANG,
            'kurir_id' => $kurirId,
        ]);
        $guardResponse->assertSessionHasErrors('posisi_barang');
        $this->assertStringContainsString('Repaint', session('errors')->first('posisi_barang'));
        $this->assertSame(Order::POSISI_DI_PUSAT, $order->fresh()->posisi_barang);

        // QC Guard must also block completing the order
        $this->post('/dashboard/pesanan', [
            'id' => $order->id,
            'status' => Order::STATUS_SELESAI,
            'serah' => 'ambil',
        ])->assertSessionHasErrors('status');
        $this->assertSame(Order::STATUS_DIPROSES, $order->fresh()->status);

        // Now complete repaint as well
        $this->post('/dashboard/pesanan/item-status', [
            'order_item_id' => $itemRepaint->id,
            'status_pengerjaan' => OrderItem::STATUS_SELESAI,
        ])->assertRedirect();

        // Now moving to menuju_cabang and di_cabang_siap succeeds
        $this->post('/dashboard/pesanan/posisi', [
            'order_id' => $order->id,
            'posisi_barang' => Order::POSISI_MENUJU_CABANG,
            'kurir_id' => $kurirId,
            'catatan' => 'Semua treatment QC oke',
        ])->assertRedirect();

        $this->post('/dashboard/pesanan/posisi', [
            'order_id' => $order->id,
            'posisi_barang' => Order::POSISI_DI_CABANG_SIAP,
            'catatan' => 'Sudah dicek fisik di cabang',
        ])->assertRedirect();

        $this->assertSame(Order::POSISI_DI_CABANG_SIAP, $order->fresh()->posisi_barang);
        $this->assertDatabaseHas('order_location_logs', [
            'order_id' => $order->id,
            'posisi_dari' => Order::POSISI_MENUJU_CABANG,
            'posisi_ke' => Order::POSISI_DI_CABANG_SIAP,
            'catatan' => 'Sudah dicek fisik di cabang',
        ]);
    }

    public function test_kasir_can_return_order_with_problematic_treatment_to_center_and_reopen_work(): void
    {
        $this->seed(BranchSeeder::class);
        $cabang = Branch::cabang()->firstOrFail();

        $kasir = User::factory()->create([
            'role' => User::ROLE_KASIR,
            'firebase_uid' => 'kasir-retur-1',
            'branch_id' => $cabang->id,
        ]);

        $whitening = Service::create(['nama' => 'Whitening', 'harga' => 30000, 'estimasi_hari' => 2, 'aktif' => true]);
        $repaint = Service::create(['nama' => 'Repaint', 'harga' => 60000, 'estimasi_hari' => 4, 'aktif' => true]);

        $this->withoutVite()->actingAsFirebase($kasir);

        $this->post('/dashboard/pesanan-toko', [
            'nama' => 'Galih',
            'no_telepon' => '08123456711',
            'branch_id' => $cabang->id,
            'sepatu' => [
                [
                    'label_sepatu' => 'Jordan 1',
                    'service_ids' => [$whitening->id, $repaint->id],
                ],
            ],
        ])->assertRedirect();

        $order = Order::with('items')->sole();
        [$itemWhitening, $itemRepaint] = $order->items->all();

        $this->post('/dashboard/pesanan', [
            'id' => $order->id,
            'status' => Order::STATUS_DIPROSES,
            'estimasi_selesai' => CarbonImmutable::now('Asia/Makassar')->addDays(2)->format('Y-m-d\TH:i'),
            'harga_item_'.$itemWhitening->id => 30000,
            'harga_item_'.$itemRepaint->id => 60000,
        ])->assertRedirect();

        $order->update(['posisi_barang' => Order::POSISI_DI_PUSAT]);

        foreach ($order->items as $item) {
            $this->post('/dashboard/pesanan/item-status', [
                'order_item_id' => $item->id,
                'status_pengerjaan' => OrderItem::STATUS_SELESAI,
            ])->assertRedirect();
        }

        $this->post('/dashboard/pesanan/posisi', [
            'order_id' => $order->id,
            'posisi_barang' => Order::POSISI_DI_CABANG_SIAP,
        ])->assertRedirect();

        // Kasir finds Repaint was missed/uneven and triggers Retur
        $this->post('/dashboard/pesanan/retur', [
            'order_id' => $order->id,
            'item_ids' => [$itemRepaint->id],
            'alasan' => 'Repaint bagian tumit masih belang',
            'posisi_tujuan' => Order::POSISI_MENUJU_PUSAT,
        ])->assertRedirect(route('staff.pesanan', ['id' => $order->id]));

        $order->refresh();
        $itemWhitening->refresh();
        $itemRepaint->refresh();

        $this->assertSame(Order::STATUS_DIPROSES, $order->status);
        $this->assertSame(Order::POSISI_MENUJU_PUSAT, $order->posisi_barang);
        $this->assertSame(OrderItem::STATUS_SELESAI, $itemWhitening->status_pengerjaan);
        $this->assertSame(OrderItem::STATUS_RETUR, $itemRepaint->status_pengerjaan);
        $this->assertNull($itemRepaint->tanggal_selesai);

        $this->assertDatabaseHas('order_item_status_logs', [
            'order_item_id' => $itemRepaint->id,
            'dicatat_oleh' => $kasir->id,
            'catatan' => 'Retur ke pusat: Repaint bagian tumit masih belang',
        ]);
        $this->assertDatabaseHas('order_location_logs', [
            'order_id' => $order->id,
            'posisi_dari' => Order::POSISI_DI_CABANG_SIAP,
            'posisi_ke' => Order::POSISI_MENUJU_PUSAT,
            'aksi' => 'retur_ke_pusat',
        ]);

        // Returned order arrives back at Pusat Pettarani
        $this->post('/dashboard/pesanan/posisi', [
            'order_id' => $order->id,
            'posisi_barang' => Order::POSISI_DI_PUSAT,
        ])->assertRedirect();

        // QC Guard blocks returning to branch until returned item is completed again
        $this->post('/dashboard/pesanan/posisi', [
            'order_id' => $order->id,
            'posisi_barang' => Order::POSISI_MENUJU_CABANG,
        ])->assertSessionHasErrors('posisi_barang');
    }
}
