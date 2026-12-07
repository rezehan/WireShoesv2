<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkStatus;
use Database\Seeders\BranchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TechnicianAndCourierAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_assign_teknisi_and_kurir_roles_with_branch_and_sync_staff_members(): void
    {
        $this->seed(BranchSeeder::class);
        $pusat = Branch::where('is_pusat', true)->firstOrFail();
        $cabang = Branch::cabang()->firstOrFail();

        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'firebase_uid' => 'admin-role-sync',
            'branch_id' => $pusat->id,
        ]);

        $staffA = User::factory()->create([
            'name' => 'Teknisi Baru',
            'role' => User::ROLE_KASIR,
            'firebase_uid' => 'uid-tek-baru',
        ]);

        $staffB = User::factory()->create([
            'name' => 'Kurir Baru',
            'role' => User::ROLE_KASIR,
            'firebase_uid' => 'uid-kur-baru',
        ]);

        $this->withoutVite()->actingAsFirebase($admin);

        $this->post('/dashboard/akun', [
            'user_id' => $staffA->id,
            'role' => User::ROLE_TEKNISI,
            'branch_id' => $pusat->id,
        ])->assertRedirect(route('staff.tim', ['tab' => 'akun']));

        $this->post('/dashboard/akun', [
            'user_id' => $staffB->id,
            'role' => User::ROLE_KURIR,
            'branch_id' => $cabang->id,
        ])->assertRedirect(route('staff.tim', ['tab' => 'akun']));

        $this->assertSame(User::ROLE_TEKNISI, $staffA->fresh()->role);
        $this->assertSame($pusat->id, $staffA->fresh()->branch_id);
        $this->assertDatabaseHas('staff_members', [
            'user_id' => $staffA->id,
            'jabatan' => 'teknisi',
        ]);

        $this->assertSame(User::ROLE_KURIR, $staffB->fresh()->role);
        $this->assertSame($cabang->id, $staffB->fresh()->branch_id);
        $this->assertDatabaseHas('staff_members', [
            'user_id' => $staffB->id,
            'jabatan' => 'kurir',
        ]);
    }

    public function test_teknisi_can_work_on_di_pusat_orders_and_is_isolated_from_other_routes(): void
    {
        $this->seed(BranchSeeder::class);
        $pusat = Branch::where('is_pusat', true)->firstOrFail();
        $cabang = Branch::cabang()->firstOrFail();

        $teknisi = User::factory()->create([
            'name' => 'Rizky Teknisi',
            'role' => User::ROLE_TEKNISI,
            'firebase_uid' => 'tek-access-1',
            'branch_id' => $pusat->id,
        ]);
        $staffTeknisiId = DB::table('staff_members')->insertGetId([
            'user_id' => $teknisi->id,
            'nama' => $teknisi->name,
            'jabatan' => 'teknisi',
        ]);

        $service = Service::create(['nama' => 'Deep Clean', 'harga' => 45000, 'estimasi_hari' => 2, 'aktif' => true]);
        $statusDiproses = WorkStatus::create(['nama' => 'Diproses', 'urutan' => 2]);
        $customer = Customer::create(['kode_unik' => 'CSTTEK01', 'nama' => 'Hendra', 'no_telepon' => '0812000001']);

        $orderPusat = Order::buatDenganNomorUnik($customer, [
            'branch_id' => $cabang->id,
            'posisi_barang' => Order::POSISI_DI_PUSAT,
            'sumber' => Order::SUMBER_TOKO,
            'status' => Order::STATUS_DIPROSES,
            'tanggal_masuk' => now()->subHour(),
            'diterima_pada' => now()->subMinutes(50),
        ]);
        $itemPusat = $orderPusat->items()->create([
            'service_id' => $service->id,
            'harga' => 45000,
            'status_id' => $statusDiproses->id,
            'status_pengerjaan' => OrderItem::STATUS_ANTRE,
            'estimasi_selesai' => now()->addHours(4),
        ]);

        $orderCabang = Order::buatDenganNomorUnik($customer, [
            'branch_id' => $cabang->id,
            'posisi_barang' => Order::POSISI_DI_CABANG_MASUK,
            'sumber' => Order::SUMBER_TOKO,
            'status' => Order::STATUS_DIPROSES,
            'tanggal_masuk' => now()->subHour(),
            'diterima_pada' => now()->subMinutes(50),
        ]);
        $itemCabang = $orderCabang->items()->create([
            'service_id' => $service->id,
            'harga' => 45000,
            'status_id' => $statusDiproses->id,
            'status_pengerjaan' => OrderItem::STATUS_ANTRE,
            'estimasi_selesai' => now()->addHours(2),
        ]);

        $this->withoutVite()->actingAsFirebase($teknisi);

        // Forbidden routes for teknisi
        foreach (['/dashboard', '/pesanan', '/kurir', '/voucher', '/tim', '/laporan', '/layanan'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/dashboard/pesanan-toko', [])->assertForbidden();

        // Teknisi sees only di_pusat orders on default tab
        $this->get('/teknisi')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TeknisiStaf')
                ->where('bagian', 'teknisi')
                ->where('summary.di_pusat', 1)
                ->has('orders', 1)
                ->where('orders.0.nomor_pesanan', $orderPusat->nomor_pesanan));

        // Cannot update treatment for order still in cabang
        $this->post('/dashboard/pesanan/item-status', [
            'order_item_id' => $itemCabang->id,
            'status_pengerjaan' => OrderItem::STATUS_SELESAI,
        ])->assertSessionHasErrors('status_pengerjaan');

        // Update treatment at pusat auto-assigns linked staff_member
        $this->post('/dashboard/pesanan/item-status', [
            'order_item_id' => $itemPusat->id,
            'status_pengerjaan' => OrderItem::STATUS_SELESAI,
            'catatan' => 'Selesai dikerjakan',
        ])->assertRedirect();

        $itemPusat->refresh();
        $this->assertSame(OrderItem::STATUS_SELESAI, $itemPusat->status_pengerjaan);
        $this->assertSame($staffTeknisiId, $itemPusat->teknisi_id);

        // Teknisi confirms dispatch to cabang
        $this->post('/dashboard/pesanan/posisi', [
            'order_id' => $orderPusat->id,
            'posisi_barang' => Order::POSISI_MENUJU_CABANG,
            'aksi' => 'kirim_ke_cabang',
        ])->assertRedirect();

        $this->assertSame(Order::POSISI_MENUJU_CABANG, $orderPusat->fresh()->posisi_barang);
    }

    public function test_kurir_can_confirm_handovers_and_is_isolated_from_other_routes(): void
    {
        $this->seed(BranchSeeder::class);
        $cabang = Branch::cabang()->firstOrFail();

        $kurir = User::factory()->create([
            'name' => 'Dedi Kurir',
            'role' => User::ROLE_KURIR,
            'firebase_uid' => 'kurir-access-1',
            'branch_id' => $cabang->id,
        ]);
        $staffKurirId = DB::table('staff_members')->insertGetId([
            'user_id' => $kurir->id,
            'nama' => $kurir->name,
            'jabatan' => 'kurir',
        ]);

        $service = Service::create(['nama' => 'Cuci', 'harga' => 20000, 'estimasi_hari' => 2, 'aktif' => true]);
        $statusDiproses = WorkStatus::create(['nama' => 'Diproses', 'urutan' => 2]);
        $customer = Customer::create(['kode_unik' => 'CSTKUR01', 'nama' => 'Sari', 'no_telepon' => '0812000002']);

        $order = Order::buatDenganNomorUnik($customer, [
            'branch_id' => $cabang->id,
            'posisi_barang' => Order::POSISI_DI_CABANG_MASUK,
            'sumber' => Order::SUMBER_TOKO,
            'status' => Order::STATUS_DIPROSES,
            'tanggal_masuk' => now()->subHour(),
            'diterima_pada' => now()->subMinutes(50),
        ]);
        $item = $order->items()->create([
            'service_id' => $service->id,
            'harga' => 20000,
            'status_id' => $statusDiproses->id,
            'status_pengerjaan' => OrderItem::STATUS_ANTRE,
            'estimasi_selesai' => now()->addHours(4),
        ]);

        $this->withoutVite()->actingAsFirebase($kurir);

        // Forbidden routes for kurir
        foreach (['/dashboard', '/pesanan', '/teknisi', '/voucher', '/tim', '/laporan', '/layanan'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/dashboard/pesanan/item-status', [
            'order_item_id' => $item->id,
            'status_pengerjaan' => OrderItem::STATUS_SELESAI,
        ])->assertForbidden();

        // Kurir sees pickup task at cabang
        $this->get('/kurir')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('KurirStaf')
                ->where('bagian', 'kurir')
                ->where('summary.jemput_cabang', 1)
                ->has('orders', 1)
                ->where('orders.0.nomor_pesanan', $order->nomor_pesanan));

        // Kurir picks up from cabang -> menuju_pusat -> di_pusat
        $this->post('/dashboard/pesanan/posisi', [
            'order_id' => $order->id,
            'posisi_barang' => Order::POSISI_MENUJU_PUSAT,
            'catatan' => 'Dibawa ke Pettarani',
        ])->assertRedirect();

        $this->assertSame(Order::POSISI_MENUJU_PUSAT, $order->fresh()->posisi_barang);
        $this->assertDatabaseHas('order_location_logs', [
            'order_id' => $order->id,
            'posisi_ke' => Order::POSISI_MENUJU_PUSAT,
            'dilakukan_oleh' => $kurir->id,
            'kurir_id' => $staffKurirId,
        ]);

        $this->post('/dashboard/pesanan/posisi', [
            'order_id' => $order->id,
            'posisi_barang' => Order::POSISI_DI_PUSAT,
        ])->assertRedirect();

        // QC guard still blocks kurir from bringing unfinished shoes back to cabang
        $this->post('/dashboard/pesanan/posisi', [
            'order_id' => $order->id,
            'posisi_barang' => Order::POSISI_MENUJU_CABANG,
        ])->assertSessionHasErrors('posisi_barang');
    }

    public function test_kasir_cannot_access_teknisi_or_kurir_workspaces(): void
    {
        $kasir = User::factory()->create([
            'role' => User::ROLE_KASIR,
            'firebase_uid' => 'kasir-isolated-1',
        ]);

        $this->withoutVite()->actingAsFirebase($kasir);

        $this->get('/teknisi')->assertForbidden();
        $this->get('/kurir')->assertForbidden();
    }

    public function test_unaccepted_orders_and_pusat_orders_are_excluded_from_courier_and_report_credits_all_technicians(): void
    {
        $this->seed(BranchSeeder::class);
        $pusat = Branch::where('is_pusat', true)->firstOrFail();
        $cabang = Branch::cabang()->firstOrFail();

        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'firebase_uid' => 'admin-bugfix-1',
            'branch_id' => $pusat->id,
        ]);
        $teknisiUser = User::factory()->create([
            'name' => 'Teknisi Satu',
            'role' => User::ROLE_TEKNISI,
            'firebase_uid' => 'tek-bugfix-1',
            'branch_id' => $pusat->id,
        ]);
        $tek1Id = DB::table('staff_members')->insertGetId([
            'user_id' => $teknisiUser->id,
            'nama' => 'Teknisi Satu',
            'jabatan' => 'teknisi',
        ]);
        $tek2Id = DB::table('staff_members')->insertGetId([
            'nama' => 'Teknisi Dua',
            'jabatan' => 'teknisi',
        ]);
        $kurirUser = User::factory()->create([
            'name' => 'Kurir Satu',
            'role' => User::ROLE_KURIR,
            'firebase_uid' => 'kur-bugfix-1',
            'branch_id' => $cabang->id,
        ]);
        DB::table('staff_members')->insert([
            'user_id' => $kurirUser->id,
            'nama' => 'Kurir Satu',
            'jabatan' => 'kurir',
        ]);

        $cuci = Service::create(['nama' => 'Cuci', 'harga' => 20000, 'estimasi_hari' => 2, 'aktif' => true]);
        $repaint = Service::create(['nama' => 'Repaint', 'harga' => 60000, 'estimasi_hari' => 3, 'aktif' => true]);
        $status = WorkStatus::create(['nama' => 'Diproses', 'urutan' => 2]);
        $customer = Customer::create(['kode_unik' => 'CSTBUG01', 'nama' => 'Lina', 'no_telepon' => '0812000099']);

        // Unaccepted order (dipesan) should not show in teknisi or kurir
        Order::buatDenganNomorUnik($customer, [
            'branch_id' => $cabang->id,
            'posisi_barang' => Order::POSISI_DI_CABANG_MASUK,
            'sumber' => Order::SUMBER_ONLINE,
            'status' => Order::STATUS_DIPESAN,
            'tanggal_masuk' => now(),
        ]);

        // Pusat order (diproses, di_pusat) should show in teknisi, NOT in kurir, and teknisi can mark it di_cabang_siap
        $orderPusat = Order::buatDenganNomorUnik($customer, [
            'branch_id' => $pusat->id,
            'posisi_barang' => Order::POSISI_DI_PUSAT,
            'sumber' => Order::SUMBER_TOKO,
            'status' => Order::STATUS_DIPROSES,
            'tanggal_masuk' => now()->subHour(),
            'diterima_pada' => now()->subMinutes(50),
        ]);
        $item1 = $orderPusat->items()->create([
            'service_id' => $cuci->id,
            'harga' => 20000,
            'status_id' => $status->id,
            'status_pengerjaan' => OrderItem::STATUS_SELESAI,
            'teknisi_id' => $tek1Id,
            'estimasi_selesai' => now()->addDay(),
            'tanggal_selesai' => now(),
        ]);
        $item2 = $orderPusat->items()->create([
            'service_id' => $repaint->id,
            'harga' => 60000,
            'status_id' => $status->id,
            'status_pengerjaan' => OrderItem::STATUS_SELESAI,
            'teknisi_id' => $tek2Id,
            'estimasi_selesai' => now()->addDay(),
            'tanggal_selesai' => now(),
        ]);
        $orderPusat->update(['teknisi_id' => $tek1Id]);

        $this->withoutVite()->actingAsFirebase($kurirUser)
            ->get('/kurir')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.jemput_cabang', 0)
                ->where('summary.antar_cabang', 0)
                ->has('orders', 0));

        $this->actingAsFirebase($teknisiUser)
            ->get('/teknisi')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders', 1)
                ->where('orders.0.cabang_is_pusat', true));

        // Teknisi marks Pusat order ready for pickup (di_cabang_siap) directly
        $this->post('/dashboard/pesanan/posisi', [
            'order_id' => $orderPusat->id,
            'posisi_barang' => Order::POSISI_DI_CABANG_SIAP,
            'aksi' => 'siap_di_pusat',
        ])->assertRedirect();

        $this->assertSame(Order::POSISI_DI_CABANG_SIAP, $orderPusat->fresh()->posisi_barang);

        // Complete the order and verify technician report credits both Teknisi Satu and Teknisi Dua
        $orderPusat->update(['status' => Order::STATUS_SELESAI]);

        $this->actingAsFirebase($admin)
            ->get('/laporan?tab=teknisi')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('baris', 2)
                ->where('baris.0.nilai.0', 'Teknisi Dua')
                ->where('baris.0.nilai.1', 1)
                ->where('baris.1.nilai.0', 'Teknisi Satu')
                ->where('baris.1.nilai.1', 1));

        // Updating role in Tim without selecting branch preserves existing branch_id
        $this->post('/dashboard/akun', [
            'user_id' => $teknisiUser->id,
            'role' => User::ROLE_KASIR,
            'branch_id' => '',
        ])->assertRedirect(route('staff.tim', ['tab' => 'akun']));

        $this->assertSame(User::ROLE_KASIR, $teknisiUser->fresh()->role);
        $this->assertSame($pusat->id, $teknisiUser->fresh()->branch_id);
    }
}
