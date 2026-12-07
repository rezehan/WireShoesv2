<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Inertia\Inertia;
use Inertia\Response;

class SwapSolePreviewController extends Controller
{
    public function index(): Response
    {
        $repairService = null;

        if (Service::query()->exists()) {
            $service = Service::aktif()
                ->where(function ($query): void {
                    $query->where('nama', 'like', '%Swap%Sole%')
                        ->orWhere('nama', 'like', '%Sole%')
                        ->orWhere('nama', 'Reparasi');
                })
                ->orderByRaw("CASE WHEN nama LIKE '%Sole%' THEN 0 WHEN nama = 'Reparasi' THEN 1 ELSE 2 END")
                ->first();

            if ($service) {
                $repairService = [
                    'id' => $service->id,
                    'key' => null,
                    'nama' => $service->nama,
                    'harga' => $service->hargaMinimum(),
                    'estimasi_hari' => $service->estimasi_hari,
                ];
            }
        } else {
            $reparasi = Service::LAYANAN_BAWAAN['reparasi'];
            $repairService = [
                'id' => null,
                'key' => 'reparasi',
                'nama' => $reparasi['nama'],
                'harga' => (float) $reparasi['harga'],
                'estimasi_hari' => $reparasi['estimasi_hari'],
            ];
        }

        return Inertia::render('SwapSolePreview', [
            'repairService' => $repairService,
        ]);
    }
}
