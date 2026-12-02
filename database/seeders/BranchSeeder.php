<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    public function run(): void
    {
        $branches = [
            [
                'kode' => 'PUSAT-PTR',
                'nama' => 'Pusat Pettarani',
                'alamat' => 'Jl. A. P. Pettarani No. 1, Makassar',
                'is_pusat' => true,
                'aktif' => true,
            ],
            [
                'kode' => 'CBG-PNK',
                'nama' => 'Cabang Panakkukang',
                'alamat' => 'Jl. Boulevard Panakkukang No. 12, Makassar',
                'is_pusat' => false,
                'aktif' => true,
            ],
            [
                'kode' => 'CBG-HDS',
                'nama' => 'Cabang Hertasning',
                'alamat' => 'Jl. Hertasning Baru No. 8, Makassar',
                'is_pusat' => false,
                'aktif' => true,
            ],
        ];

        foreach ($branches as $branch) {
            Branch::firstOrCreate(
                ['kode' => $branch['kode']],
                $branch,
            );
        }
    }
}
