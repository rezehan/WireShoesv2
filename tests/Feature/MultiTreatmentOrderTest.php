<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkStatus;
use Carbon\CarbonImmutable;
use Database\Seeders\BranchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MultiTreatmentOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_kasir_can_create_multi_shoe_multi_treatment_store_order(): void
    {
        $this->seed(BranchSeeder::class);
        $cabang = Branch::where('kode', 'CBG-MLK')->firstOrFail();

        $kasir = User::factory()->create([
            'role' => User::ROLE_KASIR,
            'firebase_uid' => 'kasir-multi-1',
            'branch_id' => $cabang->id,
        ]);

        $whitening = Service::create(['nama' => 'Whitening', 'harga' => 30000, 'estimasi_hari' => 2, 'aktif' => true]);
        $repaint = Service::create(['nama' => 'Repaint', 'harga' => 60000, 'estimasi_hari' => 4, 'aktif' => true]);
        $cuci = Service::create(['nama' => 'Cuci', 'harga' => 20000, 'estimasi_hari' => 3, 'aktif' => true]);

        $response = $this->withoutVite()
            ->actingAsFirebase($kasir)
            ->post('/dashboard/pesanan-toko', [
                'nama' => 'Raka',
                'no_telepon' => '08123456701',
                'alamat' => 'Jl. Pengayoman 10',
                'catatan' => 'Cek lem juga',
                'sepatu' => [
                    [
                        'label_sepatu' => 'Nike AF1 Putih',
                        'warna' => 'Putih',
                        'catatan' => 'Midsole menguning',
                        'service_ids' => [$whitening->id, $repaint->id],
                    ],
                    [
                        'label_sepatu' => 'Vans Old Skool',
                        'warna' => 'Hitam',
                        'service_ids' => [$cuci->id],
                    ],
                ],
            ]);

        $order = Order::with(['shoes.items.service', 'locationLogs'])->sole();

        $response->assertRedirect(route('staff.pesanan', [
            'id' => $order->id,
            'tab' => 'hari_ini',
        ]));

        $this->assertSame($cabang->id, $order->branch_id);
        $this->assertSame(Order::POSISI_DI_CABANG_MASUK, $order->posisi_barang);
        $this->assertCount(2, $order->shoes);
        $this->assertCount(3, $order->items);
        $this->assertSame('110000.00', $order->total_harga);
        $this->assertSame('Nike AF1 Putih', $order->shoes[0]->label_sepatu);
        $this->assertCount(2, $order->shoes[0]->items);
        $this->assertSame('Vans Old Skool', $order->shoes[1]->label_sepatu);
        $this->assertCount(1, $order->shoes[1]->items);

        foreach ($order->items as $item) {
            $this->assertSame(OrderItem::STATUS_ANTRE, $item->status_pengerjaan);
            $this->assertDatabaseHas('order_item_status_logs', [
                'order_item_id' => $item->id,
                'dicatat_oleh' => $kasir->id,
            ]);
        }

        $this->assertDatabaseHas('order_location_logs', [
            'order_id' => $order->id,
            'posisi_ke' => Order::POSISI_DI_CABANG_MASUK,
            'aksi' => 'pesanan_dibuat',
            'dilakukan_oleh' => $kasir->id,
        ]);
    }

    public function test_customer_can_place_multi_shoe_multi_treatment_online_order(): void
    {
        $this->seed(BranchSeeder::class);
        $cabang = Branch::where('kode', 'CBG-MLK')->firstOrFail();

        $pelanggan = User::factory()->create([
            'role' => User::ROLE_PELANGGAN,
            'firebase_uid' => 'cust-multi-1',
        ]);

        $whitening = Service::create(['nama' => 'Whitening', 'harga' => 30000, 'estimasi_hari' => 2, 'aktif' => true]);
        $repaint = Service::create(['nama' => 'Repaint', 'harga' => 60000, 'estimasi_hari' => 4, 'aktif' => true]);

        $this->withoutVite()
            ->actingAsFirebase($pelanggan)
            ->post('/layanan/pesanan', [
                'nama' => 'Fajar',
                'alamat' => 'Jl. Mallengkeri Raya 22',
                'no_telepon' => '08123456702',
                'branch_id' => $cabang->id,
                'metode_serah_terima' => 'antar',
                'sepatu' => [
                    [
                        'label_sepatu' => 'Adidas Samba',
                        'warna' => 'Putih Hijau',
                        'service_ids' => [$whitening->id, $repaint->id],
                    ],
                ],
            ])
            ->assertRedirect('/layanan');

        $order = Order::with(['shoes', 'items'])->sole();

        $this->assertSame(Order::SUMBER_ONLINE, $order->sumber);
        $this->assertSame($cabang->id, $order->branch_id);
        $this->assertSame(Order::POSISI_DI_CABANG_MASUK, $order->posisi_barang);
        $this->assertSame('antar', $order->metode_serah_terima);
        $this->assertCount(1, $order->shoes);
        $this->assertCount(2, $order->items);
        $this->assertSame('90000.00', $order->total_harga);
    }

    public function test_treatment_status_updates_independently_and_order_status_does_not_overwrite_items(): void
    {
        $kasir = User::factory()->create([
            'role' => User::ROLE_KASIR,
            'firebase_uid' => 'kasir-indep-1',
        ]);
        $teknisi1 = DB::table('staff_members')->insertGetId(['nama' => 'Teknisi A', 'jabatan' => 'teknisi']);
        $teknisi2 = DB::table('staff_members')->insertGetId(['nama' => 'Teknisi B', 'jabatan' => 'teknisi']);

        $whitening = Service::create(['nama' => 'Whitening', 'harga' => 30000, 'estimasi_hari' => 2, 'aktif' => true]);
        $repaint = Service::create(['nama' => 'Repaint', 'harga' => 60000, 'estimasi_hari' => 4, 'aktif' => true]);

        $this->withoutVite()->actingAsFirebase($kasir);

        $this->post('/dashboard/pesanan-toko', [
            'nama' => 'Nadia',
            'no_telepon' => '08123456703',
            'sepatu' => [
                [
                    'label_sepatu' => 'New Balance 550',
                    'service_ids' => [$whitening->id, $repaint->id],
                ],
            ],
        ])->assertRedirect();

        $order = Order::with('items')->sole();
        [$itemWhitening, $itemRepaint] = $order->items->all();
        $initialStatusId = $itemWhitening->status_id;

        $estimasi = CarbonImmutable::now('Asia/Makassar')->addDays(2)->format('Y-m-d\TH:i');

        $this->post('/dashboard/pesanan', [
            'id' => $order->id,
            'status' => Order::STATUS_DIPROSES,
            'estimasi_selesai' => $estimasi,
            'harga_item_'.$itemWhitening->id => 35000,
            'harga_item_'.$itemRepaint->id => 65000,
        ])->assertRedirect();

        $itemWhitening->refresh();
        $itemRepaint->refresh();
        $this->assertSame($initialStatusId, $itemWhitening->status_id);
        $this->assertSame($initialStatusId, $itemRepaint->status_id);
        $this->assertSame(OrderItem::STATUS_ANTRE, $itemWhitening->status_pengerjaan);
        $this->assertSame(OrderItem::STATUS_ANTRE, $itemRepaint->status_pengerjaan);

        // Update only whitening to selesai, leave repaint in dikerjakan
        $this->post('/dashboard/pesanan/item-status', [
            'order_item_id' => $itemWhitening->id,
            'status_pengerjaan' => OrderItem::STATUS_SELESAI,
            'teknisi_id' => $teknisi1,
            'catatan' => 'Whitening bersih maksimal',
        ])->assertRedirect();

        $this->post('/dashboard/pesanan/item-status', [
            'order_item_id' => $itemRepaint->id,
            'status_pengerjaan' => OrderItem::STATUS_DIKERJAKAN,
            'teknisi_id' => $teknisi2,
            'catatan' => 'Lapisan cat pertama',
        ])->assertRedirect();

        $itemWhitening->refresh();
        $itemRepaint->refresh();

        $this->assertSame(OrderItem::STATUS_SELESAI, $itemWhitening->status_pengerjaan);
        $this->assertSame($teknisi1, $itemWhitening->teknisi_id);
        $this->assertNotNull($itemWhitening->tanggal_selesai);

        $this->assertSame(OrderItem::STATUS_DIKERJAKAN, $itemRepaint->status_pengerjaan);
        $this->assertSame($teknisi2, $itemRepaint->teknisi_id);
        $this->assertNull($itemRepaint->tanggal_selesai);

        $selesaiStatusId = WorkStatus::where('nama', 'Selesai')->value('id');
        $dikerjakanStatusId = WorkStatus::where('nama', 'Dikerjakan')->value('id');

        $this->assertDatabaseHas('order_item_status_logs', [
            'order_item_id' => $itemWhitening->id,
            'status_id' => $selesaiStatusId,
            'dicatat_oleh' => $kasir->id,
            'catatan' => 'Whitening bersih maksimal',
        ]);
        $this->assertDatabaseHas('order_item_status_logs', [
            'order_item_id' => $itemRepaint->id,
            'status_id' => $dikerjakanStatusId,
            'dicatat_oleh' => $kasir->id,
            'catatan' => 'Lapisan cat pertama',
        ]);

        // List view uses StoreOrderForm only (no duplicate legacy store form)
        $this->get('/pesanan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('forms', 0)
                ->has('storeOrderOptions.services', 2));
    }
}
