<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('orders')
            ->where(function ($query): void {
                $query->where('status', 'selesai')
                    ->orWhereNotNull('diambil_pada')
                    ->orWhereNotNull('diantar_pada');
            })
            ->where('posisi_barang', '!=', 'di_cabang_siap')
            ->update(['posisi_barang' => 'di_cabang_siap']);
    }

    public function down(): void
    {
        // Tidak ada rollback untuk sinkronisasi data posisi pesanan selesai.
    }
};
