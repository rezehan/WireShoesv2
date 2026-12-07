<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SwapSolePreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_swap_sole_preview_page_with_fallback_service(): void
    {
        $this->withoutVite()
            ->get('/preview-swapsole')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SwapSolePreview')
                ->where('repairService.nama', 'Reparasi')
                ->where('repairService.harga', 35000));
    }

    public function test_swap_sole_preview_uses_active_service_catalog_when_present(): void
    {
        $service = Service::create([
            'nama' => 'Swap Sole Premium',
            'harga' => 120000,
            'estimasi_hari' => 7,
            'aktif' => true,
        ]);

        $this->withoutVite()
            ->get('/preview-swapsole')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SwapSolePreview')
                ->where('repairService.id', $service->id)
                ->where('repairService.nama', 'Swap Sole Premium')
                ->where('repairService.harga', 120000));
    }

    public function test_customer_receives_swap_sole_prefill_on_services_page(): void
    {
        $customer = User::factory()->create([
            'role' => User::ROLE_PELANGGAN,
            'firebase_uid' => 'cust-swap-1',
        ]);

        Service::create([
            'nama' => 'Reparasi',
            'harga' => 35000,
            'estimasi_hari' => 5,
            'aktif' => true,
        ]);

        $this->withoutVite()
            ->actingAsFirebase($customer)
            ->get('/layanan?label_sepatu=Nike+Dunk&warna=Putih+Bersih&catatan=Cup+Sole+Gum&treatment=Reparasi')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('LayananView')
                ->where('prefill.label_sepatu', 'Nike Dunk')
                ->where('prefill.warna', 'Putih Bersih')
                ->where('prefill.catatan', 'Cup Sole Gum')
                ->where('prefill.treatment', 'Reparasi'));
    }
}
