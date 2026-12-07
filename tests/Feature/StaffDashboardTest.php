<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class StaffDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function createStaff(string $role = User::ROLE_ADMIN, string $uid = 'staff-uid-1'): User
    {
        return User::factory()->create([
            'role' => $role,
            'firebase_uid' => $uid,
        ]);
    }

    public function test_customer_is_redirected_from_staff_dashboard(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_PELANGGAN,
            'firebase_uid' => 'cust-1',
        ]);

        $this->withoutVite()
            ->actingAsFirebase($customer)
            ->get('/dashboard')
            ->assertRedirect('/');
    }

    public function test_unverified_staff_is_redirected_to_verification_notice(): void
    {
        $staff = User::factory()->unverified()->create([
            'role' => User::ROLE_KASIR,
            'firebase_uid' => 'kasir-unverified',
        ]);

        $this->withoutVite()
            ->actingAsFirebase($staff)
            ->get('/dashboard')
            ->assertRedirect('/verify-email');
    }

    public function test_kasir_can_access_summary_and_orders_but_is_forbidden_from_admin_sections(): void
    {
        $kasir = $this->createStaff(User::ROLE_KASIR, 'kasir-1');

        $this->withoutVite()->actingAsFirebase($kasir);

        $today = CarbonImmutable::today('Asia/Makassar');

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('bagian', 'ringkasan')
                ->where('bulanStatistik', $today->format('Y-m'))
                ->has('cards')
                ->has('pilihanBulan', 12)
                ->has('statistikPesanan', $today->daysInMonth));

        $this->get('/dashboard?bulan=2026-10')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('bulanStatistik', '2026-10')
                ->has('statistikPesanan', 31));

        $this->get('/pesanan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PesananStaf')
                ->where('bagian', 'pesanan'));

        foreach (['/voucher', '/pelanggan', '/staf/layanan', '/tim', '/laporan'] as $adminUrl) {
            $this->get($adminUrl)->assertForbidden();
        }

        $this->post('/dashboard/layanan', [])->assertForbidden();
    }

    public function test_legacy_bagian_query_parameter_redirects_to_clean_staff_route(): void
    {
        $admin = $this->createStaff(User::ROLE_ADMIN, 'admin-1');

        $this->withoutVite()
            ->actingAsFirebase($admin)
            ->get('/dashboard?bagian=voucher')
            ->assertRedirect('/voucher');
    }

    public function test_kasir_can_create_store_order_and_process_to_completion(): void
    {
        $kasir = $this->createStaff(User::ROLE_KASIR, 'kasir-2');
        $service = Service::create([
            'nama' => 'Cuci',
            'harga' => 20000,
            'estimasi_hari' => 3,
            'aktif' => true,
        ]);
        $teknisiId = DB::table('staff_members')->insertGetId([
            'nama' => 'Budi Teknisi',
            'jabatan' => 'teknisi',
        ]);

        $this->withoutVite()->actingAsFirebase($kasir);

        $createResponse = $this->post('/dashboard/pesanan-toko', [
            'nama' => 'Andi',
            'no_telepon' => '08123456789',
            'alamat' => 'Jl. Merdeka 1',
            'service_id' => $service->id,
            'catatan' => 'Kotor berat',
        ]);

        $order = Order::with('items')->sole();
        $item = $order->items->sole();

        $createResponse->assertRedirect(route('staff.pesanan', [
            'id' => $order->id,
            'tab' => 'hari_ini',
        ]));

        $this->assertSame(Order::SUMBER_TOKO, $order->sumber);
        $this->assertSame(Order::STATUS_DIPESAN, $order->status);
        $this->assertSame('ambil', $order->metode_serah_terima);

        $this->get('/pesanan?id='.$order->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('detail.Nomor HP', '08123456789')
                ->where('detail.Alamat', 'Jl. Merdeka 1')
                ->where('forms.0.fields', fn ($fields) => collect($fields)->every(
                    fn ($field) => ! in_array($field['name'], ['serah', 'metode_serah_terima', 'kurir_id', 'estimasi_antar'], true),
                )));

        $estimasi = CarbonImmutable::now('Asia/Makassar')->addDays(2)->format('Y-m-d\TH:i');

        $this->post('/dashboard/pesanan', [
            'id' => $order->id,
            'status' => Order::STATUS_DIPROSES,
            'estimasi_selesai' => $estimasi,
            'harga_item_'.$item->id => 25000,
            'teknisi_id' => $teknisiId,
        ])->assertRedirect(route('staff.pesanan', ['id' => $order->id]));

        $order->refresh();
        $item->refresh();
        $this->assertSame(Order::STATUS_DIPROSES, $order->status);
        $this->assertSame('25000.00', $item->harga);
        $this->assertSame($teknisiId, $order->teknisi_id);
        $this->assertNotNull($order->diterima_pada);

        $this->get('/pesanan?id='.$order->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('forms.0.fields', function ($fields): bool {
                    $serah = collect($fields)->firstWhere('name', 'serah');

                    return $serah !== null && $serah['options'] === [
                        '' => 'Belum diserahterimakan',
                        'ambil' => 'Sudah diambil',
                    ];
                }));

        $this->post('/dashboard/pesanan/item-status', [
            'order_item_id' => $item->id,
            'status_pengerjaan' => OrderItem::STATUS_SELESAI,
            'teknisi_id' => $teknisiId,
        ])->assertRedirect();

        $this->post('/dashboard/pesanan', [
            'id' => $order->id,
            'status' => Order::STATUS_SELESAI,
            'serah' => 'ambil',
        ])->assertRedirect(route('staff.pesanan', ['id' => $order->id]));

        $order->refresh();
        $this->assertSame(Order::STATUS_SELESAI, $order->status);
        $this->assertSame($teknisiId, $order->teknisi_id);
        $this->assertNotNull($order->diambil_pada);
    }

    public function test_searching_older_order_number_locates_it_in_history_tab(): void
    {
        $kasir = $this->createStaff(User::ROLE_KASIR, 'kasir-search');
        $customer = Customer::create([
            'kode_unik' => 'CSTSRCH001',
            'nama' => 'Dina',
            'no_telepon' => '08123456000',
        ]);

        $oldOrder = Order::buatDenganNomorUnik($customer, [
            'sumber' => Order::SUMBER_TOKO,
            'status' => Order::STATUS_SELESAI,
            'tanggal_masuk' => CarbonImmutable::now('Asia/Makassar')->subDays(3),
            'dibuat_oleh' => $kasir->id,
        ]);

        $this->withoutVite()
            ->actingAsFirebase($kasir)
            ->get('/pesanan?q='.$oldOrder->nomor_pesanan)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PesananStaf')
                ->where('tab', 'riwayat')
                ->has('baris', 1)
                ->where('baris.0.nilai.0', $oldOrder->nomor_pesanan));
    }

    public function test_order_under_sixty_minutes_late_shows_59_minutes_and_is_excluded_from_voucher_queue(): void
    {
        $admin = $this->createStaff(User::ROLE_ADMIN, 'admin-late-edge');
        $service = Service::create(['nama' => 'Cuci', 'harga' => 20000, 'estimasi_hari' => 2, 'aktif' => true]);
        $statusSelesai = WorkStatus::create(['nama' => 'Selesai', 'urutan' => 3]);
        $customer = Customer::create([
            'kode_unik' => 'CSTLATE001',
            'nama' => 'Tono',
            'no_telepon' => '08123456111',
        ]);

        $estimasi = now()->subHours(2);
        $order = Order::buatDenganNomorUnik($customer, [
            'sumber' => Order::SUMBER_TOKO,
            'status' => Order::STATUS_SELESAI,
            'tanggal_masuk' => now()->subDay(),
            'dibuat_oleh' => $admin->id,
        ]);
        $order->items()->create([
            'service_id' => $service->id,
            'harga' => 20000,
            'status_id' => $statusSelesai->id,
            'estimasi_selesai' => $estimasi,
            'tanggal_selesai' => $estimasi->copy()->addMinutes(59)->addSeconds(10),
        ]);

        $this->withoutVite()->actingAsFirebase($admin);

        $this->get('/laporan?tab=pesanan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('baris.0.nilai.0', $order->nomor_pesanan)
                ->where('baris.0.nilai.2', '08123456111')
                ->where('baris.0.nilai.6', '59 menit'));

        $this->get('/voucher')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ringkasan.perlu_terbit', 0)
                ->has('antrean.items', 0));
    }

    public function test_admin_can_issue_and_apply_compensation_voucher(): void
    {
        $admin = $this->createStaff(User::ROLE_ADMIN, 'admin-voucher');
        $service = Service::create(['nama' => 'Cuci', 'harga' => 20000, 'estimasi_hari' => 2, 'aktif' => true]);
        $statusSelesai = WorkStatus::create(['nama' => 'Selesai', 'urutan' => 3]);
        $customer = Customer::create([
            'kode_unik' => 'CSTVOUCH001',
            'nama' => 'Siti',
            'no_telepon' => '0811111111',
        ]);

        $lateOrder = Order::buatDenganNomorUnik($customer, [
            'sumber' => Order::SUMBER_TOKO,
            'status' => Order::STATUS_SELESAI,
            'tanggal_masuk' => now()->subDays(3),
            'dibuat_oleh' => $admin->id,
        ]);
        $lateOrder->items()->create([
            'service_id' => $service->id,
            'harga' => 20000,
            'status_id' => $statusSelesai->id,
            'estimasi_selesai' => now()->subHours(3),
            'tanggal_selesai' => now()->subHour(),
        ]);

        $targetOrder = Order::buatDenganNomorUnik($customer, [
            'sumber' => Order::SUMBER_TOKO,
            'status' => Order::STATUS_SELESAI,
            'tanggal_masuk' => now()->subDay(),
            'dibuat_oleh' => $admin->id,
        ]);
        $targetOrder->items()->create([
            'service_id' => $service->id,
            'harga' => 30000,
            'status_id' => $statusSelesai->id,
            'estimasi_selesai' => now()->addHour(),
            'tanggal_selesai' => now(),
        ]);

        $this->withoutVite()->actingAsFirebase($admin);

        $this->get('/voucher')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('VoucherStaf')
                ->where('bagian', 'voucher')
                ->where('tarifPerJam', 5000)
                ->where('ringkasan.perlu_terbit', 1)
                ->where('antrean.items.0.jam_terlambat', 2)
                ->where('antrean.items.0.nilai_kompensasi', 10000)
                ->has('antrean.items', 1));

        $this->post('/dashboard/terbit', [
            'nomor' => $lateOrder->nomor_pesanan,
            'hari' => 30,
        ])->assertRedirect(route('staff.voucher'));

        $this->assertDatabaseHas('vouchers', [
            'order_id' => $lateOrder->id,
            'nilai' => 10000,
        ]);

        $this->post('/dashboard/pakai', [
            'asal' => $lateOrder->nomor_pesanan,
            'tujuan' => $targetOrder->nomor_pesanan,
        ])->assertRedirect(route('staff.voucher'));

        $this->assertDatabaseHas('vouchers', [
            'order_id' => $lateOrder->id,
            'dipakai_di_order_id' => $targetOrder->id,
        ]);

        $this->get('/voucher?status=terpakai')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('VoucherStaf')
                ->where('activeTab', 'riwayat')
                ->where('statusFilter', 'terpakai')
                ->has('voucher.items', 1)
                ->where('voucher.items.0.nomor_asal', $lateOrder->nomor_pesanan));

        $this->get('/voucher?status=terbit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activeTab', 'riwayat')
                ->where('statusFilter', 'terbit')
                ->has('voucher.items', 0));
    }

    public function test_admin_can_manage_services_team_attendance_customers_and_reports(): void
    {
        $admin = $this->createStaff(User::ROLE_ADMIN, 'admin-all');
        $kasir = $this->createStaff(User::ROLE_KASIR, 'kasir-all');
        $customer = Customer::create([
            'kode_unik' => 'CSTALL0001',
            'nama' => 'Budi',
            'no_telepon' => '0822222222',
            'alamat' => 'Jl. Kenanga 5',
        ]);

        $this->withoutVite()->actingAsFirebase($admin);

        // Layanan
        $this->get('/staf/layanan')->assertOk();
        $this->post('/dashboard/layanan', [
            'nama' => 'Deep Clean',
            'harga' => 45000,
            'estimasi_hari' => 4,
            'aktif' => true,
        ])->assertRedirect();
        $this->assertDatabaseHas('services', ['nama' => 'Deep Clean', 'harga' => '45000.00']);

        // Tim: pekerja, akun, absensi
        $this->get('/tim')->assertOk();
        $this->post('/dashboard/pekerja', [
            'nama' => 'Joko Kurir',
            'jabatan' => 'kurir',
        ])->assertRedirect(route('staff.tim', ['tab' => 'akun']));

        $pekerjaId = DB::table('staff_members')->where('nama', 'Joko Kurir')->value('id');
        $this->assertNotNull($pekerjaId);

        $this->post('/dashboard/akun', [
            'user_id' => $kasir->id,
            'role' => User::ROLE_ADMIN,
        ])->assertRedirect(route('staff.tim', ['tab' => 'akun']));
        $this->assertSame(User::ROLE_ADMIN, $kasir->fresh()->role);

        $this->post('/dashboard/absensi', [
            'staff_member_id' => $pekerjaId,
            'tanggal' => CarbonImmutable::today('Asia/Makassar')->toDateString(),
            'status' => 'hadir',
            'jam_masuk' => '08:00',
            'jam_pulang' => '17:00',
            'catatan' => 'Tepat waktu',
        ])->assertRedirect(route('staff.tim', ['tab' => 'absensi']));
        $this->assertDatabaseHas('staff_attendances', [
            'staff_member_id' => $pekerjaId,
            'status' => 'hadir',
        ]);

        // Pelanggan
        $this->get('/pelanggan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('kolom', ['Nama', 'Nomor HP', 'Alamat', 'Jumlah pesanan'])
                ->where('baris.0.nilai.2', 'Jl. Kenanga 5'));
        $this->get('/pelanggan?id='.$customer->id)->assertOk();

        // Laporan semua tab
        foreach (['pesanan', 'voucher', 'teknisi', 'kurir', 'absensi'] as $tab) {
            $this->get('/laporan?tab='.$tab)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Dashboard')
                    ->where('bagian', 'laporan')
                    ->where('tab', $tab));
        }
    }

    public function test_summary_shows_all_unfinished_orders_regardless_of_estimate_date(): void
    {
        $kasir = $this->createStaff(User::ROLE_KASIR, 'kasir-ringkasan');
        $service = Service::create(['nama' => 'Cuci', 'harga' => 20000, 'estimasi_hari' => 5, 'aktif' => true]);
        $status = WorkStatus::create(['nama' => 'Diproses', 'urutan' => 2]);
        $customer = Customer::create([
            'kode_unik' => 'CSTRING001',
            'nama' => 'Rina',
            'no_telepon' => '08123450000',
        ]);

        $orderDipesan = Order::buatDenganNomorUnik($customer, [
            'sumber' => Order::SUMBER_TOKO,
            'status' => Order::STATUS_DIPESAN,
            'tanggal_masuk' => now()->subHours(2),
            'dibuat_oleh' => $kasir->id,
        ]);

        $orderDiprosesFuture = Order::buatDenganNomorUnik($customer, [
            'sumber' => Order::SUMBER_ONLINE,
            'status' => Order::STATUS_DIPROSES,
            'tanggal_masuk' => now()->subHour(),
            'dibuat_oleh' => $kasir->id,
        ]);
        $orderDiprosesFuture->items()->create([
            'service_id' => $service->id,
            'harga' => 20000,
            'status_id' => $status->id,
            'estimasi_selesai' => now()->addDays(5),
        ]);

        Order::buatDenganNomorUnik($customer, [
            'sumber' => Order::SUMBER_TOKO,
            'status' => Order::STATUS_SELESAI,
            'tanggal_masuk' => now()->subDays(2),
            'dibuat_oleh' => $kasir->id,
        ]);

        Order::buatDenganNomorUnik($customer, [
            'sumber' => Order::SUMBER_TOKO,
            'status' => Order::STATUS_DIBATALKAN,
            'tanggal_masuk' => now()->subDays(2),
            'dibuat_oleh' => $kasir->id,
        ]);

        $this->withoutVite()
            ->actingAsFirebase($kasir)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('cards.Pesanan belum selesai', 2)
                ->has('baris', 2)
                ->where('baris.0.nilai.0', $orderDipesan->nomor_pesanan)
                ->where('baris.1.nilai.0', $orderDiprosesFuture->nomor_pesanan));
    }

    public function test_courier_order_requires_diantar_status_before_selesai_and_tracks_delivery(): void
    {
        $admin = $this->createStaff(User::ROLE_ADMIN, 'admin-courier');
        $kasir = $this->createStaff(User::ROLE_KASIR, 'kasir-courier');
        $service = Service::create(['nama' => 'Cuci', 'harga' => 20000, 'estimasi_hari' => 2, 'aktif' => true]);
        $statusDipesan = WorkStatus::create(['nama' => 'Dipesan', 'urutan' => 1]);
        $kurirId = DB::table('staff_members')->insertGetId([
            'nama' => 'Surya Kurir',
            'jabatan' => 'kurir',
        ]);
        $customer = Customer::create([
            'kode_unik' => 'CSTANTAR01',
            'nama' => 'Bima',
            'no_telepon' => '08123456780',
        ]);

        $order = Order::buatDenganNomorUnik($customer, [
            'sumber' => Order::SUMBER_ONLINE,
            'status' => Order::STATUS_DIPESAN,
            'metode_serah_terima' => 'antar',
            'tanggal_masuk' => now()->subMinutes(10),
            'dibuat_oleh' => $kasir->id,
        ]);
        $item = $order->items()->create([
            'service_id' => $service->id,
            'harga' => 20000,
            'status_id' => $statusDipesan->id,
        ]);

        $this->withoutVite()->actingAsFirebase($kasir);

        $estimasiSelesai = CarbonImmutable::now('Asia/Makassar')->addDays(2)->format('Y-m-d\TH:i');

        $this->post('/dashboard/pesanan', [
            'id' => $order->id,
            'status' => Order::STATUS_DIPROSES,
            'estimasi_selesai' => $estimasiSelesai,
            'harga_item_'.$item->id => 25000,
        ])->assertRedirect(route('staff.pesanan', ['id' => $order->id]));

        $this->get('/pesanan?id='.$order->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('forms.0.fields.1.name', 'status')
                ->where('forms.0.fields.1.options', [
                    Order::STATUS_DIPROSES => 'Diproses',
                    Order::STATUS_DIANTAR => 'Sedang diantar',
                    Order::STATUS_DIBATALKAN => 'Dibatalkan',
                ]));

        $estimasiAntar = CarbonImmutable::now('Asia/Makassar')->addHours(3)->format('Y-m-d\TH:i');

        $this->post('/dashboard/pesanan', [
            'id' => $order->id,
            'status' => Order::STATUS_SELESAI,
            'kurir_id' => $kurirId,
            'estimasi_antar' => $estimasiAntar,
        ])->assertSessionHasErrors('status');

        $this->assertSame(Order::STATUS_DIPROSES, $order->fresh()->status);

        $this->post('/dashboard/pesanan', [
            'id' => $order->id,
            'status' => Order::STATUS_DIANTAR,
        ])->assertSessionHasErrors('kurir_id');

        $this->post('/dashboard/pesanan', [
            'id' => $order->id,
            'status' => Order::STATUS_DIANTAR,
            'kurir_id' => $kurirId,
        ])->assertSessionHasErrors('estimasi_antar');

        $this->post('/dashboard/pesanan', [
            'id' => $order->id,
            'status' => Order::STATUS_DIANTAR,
            'kurir_id' => $kurirId,
            'estimasi_antar' => $estimasiAntar,
        ])->assertSessionHasErrors('status');

        $this->post('/dashboard/pesanan/item-status', [
            'order_item_id' => $item->id,
            'status_pengerjaan' => OrderItem::STATUS_SELESAI,
        ])->assertRedirect();

        $this->post('/dashboard/pesanan', [
            'id' => $order->id,
            'status' => Order::STATUS_DIANTAR,
            'kurir_id' => $kurirId,
            'estimasi_antar' => $estimasiAntar,
        ])->assertRedirect(route('staff.pesanan', ['id' => $order->id]));

        $order->refresh();
        $item->refresh();
        $this->assertSame(Order::STATUS_DIANTAR, $order->status);
        $this->assertNull($order->diantar_pada);
        $this->assertNotNull($item->tanggal_selesai);
        $this->assertSame(OrderItem::STATUS_SELESAI, $item->status_pengerjaan);
        $this->assertDatabaseHas('work_statuses', ['nama' => 'Selesai']);
        $selesaiStatusId = WorkStatus::where('nama', 'Selesai')->value('id');
        $this->assertDatabaseHas('order_item_status_logs', [
            'order_item_id' => $item->id,
            'status_id' => $selesaiStatusId,
        ]);

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('cards.Pesanan belum selesai', 1)
                ->where('baris.0.nilai.0', $order->nomor_pesanan)
                ->where('baris.0.nilai.2', '08123456780')
                ->where('baris.0.nilai.4', 'Sedang diantar'));

        $this->get('/pesanan?id='.$order->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('detail.Status', 'Sedang diantar')
                ->where('detail.Cara serah terima', 'Diantar kurir')
                ->where('forms.0.fields.1.options', [
                    Order::STATUS_DIANTAR => 'Sedang diantar',
                    Order::STATUS_SELESAI => 'Selesai',
                ])
                ->where('forms.0.fields', fn ($fields) => collect($fields)->every(
                    fn ($field) => ! in_array($field['name'], ['serah', 'metode_serah_terima'], true),
                )));

        $initialTanggalSelesai = $item->tanggal_selesai->toDateTimeString();

        $this->post('/dashboard/pesanan', [
            'id' => $order->id,
            'status' => Order::STATUS_SELESAI,
            'kurir_id' => $kurirId,
            'estimasi_antar' => $estimasiAntar,
        ])->assertRedirect(route('staff.pesanan', ['id' => $order->id]));

        $order->refresh();
        $item->refresh();
        $this->assertSame(Order::STATUS_SELESAI, $order->status);
        $this->assertNotNull($order->diantar_pada);
        $this->assertSame($initialTanggalSelesai, $item->tanggal_selesai->toDateTimeString());

        $this->actingAsFirebase($admin)
            ->get('/laporan?tab=kurir')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('baris.0.nilai.0', 'Surya Kurir')
                ->where('baris.0.nilai.1', 1));
    }

    public function test_pickup_order_cannot_transition_to_diantar(): void
    {
        $kasir = $this->createStaff(User::ROLE_KASIR, 'kasir-pickup');
        $service = Service::create(['nama' => 'Cuci', 'harga' => 20000, 'estimasi_hari' => 2, 'aktif' => true]);
        $statusDiproses = WorkStatus::create(['nama' => 'Diproses', 'urutan' => 2]);
        $kurirId = DB::table('staff_members')->insertGetId([
            'nama' => 'Kurir A',
            'jabatan' => 'kurir',
        ]);
        $customer = Customer::create([
            'kode_unik' => 'CSTAMBIL01',
            'nama' => 'Rudi',
            'no_telepon' => '08123456781',
        ]);

        $order = Order::buatDenganNomorUnik($customer, [
            'sumber' => Order::SUMBER_TOKO,
            'status' => Order::STATUS_DIPROSES,
            'metode_serah_terima' => 'ambil',
            'tanggal_masuk' => now()->subHour(),
            'diterima_pada' => now()->subMinutes(50),
            'dibuat_oleh' => $kasir->id,
        ]);
        $order->items()->create([
            'service_id' => $service->id,
            'harga' => 20000,
            'status_id' => $statusDiproses->id,
            'estimasi_selesai' => now()->addDay(),
        ]);

        $this->withoutVite()
            ->actingAsFirebase($kasir)
            ->post('/dashboard/pesanan', [
                'id' => $order->id,
                'status' => Order::STATUS_DIANTAR,
                'kurir_id' => $kurirId,
                'estimasi_antar' => CarbonImmutable::now('Asia/Makassar')->addHours(2)->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame(Order::STATUS_DIPROSES, $order->fresh()->status);
    }

    public function test_admin_can_export_filtered_orders_report_as_excel_and_kasir_is_forbidden(): void
    {
        $admin = $this->createStaff(User::ROLE_ADMIN, 'admin-export');
        $kasir = $this->createStaff(User::ROLE_KASIR, 'kasir-export');
        $service = Service::create(['nama' => 'Deep Clean', 'harga' => 45000, 'estimasi_hari' => 3, 'aktif' => true]);
        $statusSelesai = WorkStatus::create(['nama' => 'Selesai', 'urutan' => 4]);

        $customerIn = Customer::create([
            'kode_unik' => 'CSTEXP01',
            'nama' => 'Rani',
            'no_telepon' => '081299988877',
        ]);
        $customerOut = Customer::create([
            'kode_unik' => 'CSTEXP02',
            'nama' => 'Tono',
            'no_telepon' => '081200011122',
        ]);

        $insideDate = CarbonImmutable::create(2026, 11, 12, 10, 0, 0, 'Asia/Makassar');
        $outsideDate = CarbonImmutable::create(2026, 11, 1, 10, 0, 0, 'Asia/Makassar');

        $orderInside = Order::buatDenganNomorUnik($customerIn, [
            'sumber' => Order::SUMBER_ONLINE,
            'status' => Order::STATUS_SELESAI,
            'metode_serah_terima' => 'antar',
            'nama_pemesan' => 'Rani',
            'no_telepon_pemesan' => '081299988877',
            'tanggal_masuk' => $insideDate->setTimezone(config('app.timezone')),
            'dibuat_oleh' => $admin->id,
        ]);
        $orderInside->items()->create([
            'service_id' => $service->id,
            'harga' => 45000,
            'status_id' => $statusSelesai->id,
            'estimasi_selesai' => $insideDate->addDays(2)->setTimezone(config('app.timezone')),
            'tanggal_selesai' => $insideDate->addDay()->setTimezone(config('app.timezone')),
        ]);

        $orderOutside = Order::buatDenganNomorUnik($customerOut, [
            'sumber' => Order::SUMBER_TOKO,
            'status' => Order::STATUS_SELESAI,
            'metode_serah_terima' => 'ambil',
            'nama_pemesan' => 'Tono',
            'no_telepon_pemesan' => '081200011122',
            'tanggal_masuk' => $outsideDate->setTimezone(config('app.timezone')),
            'dibuat_oleh' => $admin->id,
        ]);
        $orderOutside->items()->create([
            'service_id' => $service->id,
            'harga' => 45000,
            'status_id' => $statusSelesai->id,
            'estimasi_selesai' => $outsideDate->addDays(2)->setTimezone(config('app.timezone')),
            'tanggal_selesai' => $outsideDate->addDay()->setTimezone(config('app.timezone')),
        ]);

        $this->withoutVite()
            ->actingAsFirebase($kasir)
            ->get('/laporan/pesanan/export?mulai=2026-11-10&akhir=2026-11-15')
            ->assertForbidden();

        $this->actingAsFirebase($admin)
            ->get('/laporan/pesanan/export?mulai=2026-11-15&akhir=2026-11-10')
            ->assertSessionHasErrors('akhir');

        $response = $this->actingAsFirebase($admin)
            ->get('/laporan/pesanan/export?mulai=2026-11-10&akhir=2026-11-15');

        $response->assertOk()
            ->assertDownload('laporan-pesanan-2026-11-10-sd-2026-11-15.xlsx');

        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('content-type'),
        );

        $file = $response->getFile();
        $filePath = $file->getPathname();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($filePath) === true);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if (is_file($filePath)) {
            @unlink($filePath);
        }

        $this->assertIsString($sheetXml);
        $this->assertStringContainsString($orderInside->nomor_pesanan, $sheetXml);
        $this->assertStringContainsString('Rani', $sheetXml);
        $this->assertStringContainsString('081299988877', $sheetXml);
        $this->assertStringContainsString('Deep Clean', $sheetXml);
        $this->assertStringNotContainsString($orderOutside->nomor_pesanan, $sheetXml);
        $this->assertStringNotContainsString('081200011122', $sheetXml);
    }
}
