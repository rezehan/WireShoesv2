<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BranchSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            Branch::updateOrCreate(
                ['kode' => 'PUSAT-PTR'],
                [
                    'nama' => 'Cabang Pettarani',
                    'alamat' => 'Jl. Pettarani 2',
                    'is_pusat' => true,
                    'aktif' => true,
                ],
            );

            $mallengkeri = Branch::updateOrCreate(
                ['kode' => 'CBG-MLK'],
                [
                    'nama' => 'Cabang Mallengkeri',
                    'alamat' => 'Jl. Mallengkeri Raya',
                    'is_pusat' => false,
                    'aktif' => true,
                ],
            );

            Branch::updateOrCreate(
                ['kode' => 'CBG-PRT'],
                [
                    'nama' => 'Cabang Perintis',
                    'alamat' => 'Jl. Perintis 2',
                    'is_pusat' => false,
                    'aktif' => true,
                ],
            );

            $legacyIds = Branch::query()
                ->whereIn('kode', ['CBG-PNK', 'CBG-HDS'])
                ->pluck('id');

            if ($legacyIds->isNotEmpty()) {
                DB::table('users')
                    ->whereIn('branch_id', $legacyIds)
                    ->update(['branch_id' => $mallengkeri->id]);

                DB::table('orders')
                    ->whereIn('branch_id', $legacyIds)
                    ->update(['branch_id' => $mallengkeri->id]);

                Branch::query()
                    ->whereIn('id', $legacyIds)
                    ->delete();
            }
        });
    }
}
