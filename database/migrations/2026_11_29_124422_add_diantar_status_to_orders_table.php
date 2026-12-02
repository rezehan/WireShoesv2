<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->ubahOrders(function (Blueprint $table): void {
                $table->enum('status', [
                    'dipesan',
                    'diproses',
                    'diantar',
                    'selesai',
                    'dibatalkan',
                ])->default('dipesan')->change();
            });

            return;
        }

        DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM('dipesan', 'diproses', 'diantar', 'selesai', 'dibatalkan') NOT NULL DEFAULT 'dipesan'");
    }

    public function down(): void
    {
        DB::table('orders')->where('status', 'diantar')->update(['status' => 'diproses']);

        if (DB::getDriverName() === 'sqlite') {
            $this->ubahOrders(function (Blueprint $table): void {
                $table->enum('status', [
                    'dipesan',
                    'diproses',
                    'selesai',
                    'dibatalkan',
                ])->default('dipesan')->change();
            });

            return;
        }

        DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM('dipesan', 'diproses', 'selesai', 'dibatalkan') NOT NULL DEFAULT 'dipesan'");
    }

    private function ubahOrders(Closure $changes): void
    {
        $triggers = DB::table('sqlite_master')
            ->where('type', 'trigger')
            ->where('tbl_name', 'orders')
            ->pluck('sql', 'name');

        Schema::table('orders', $changes);

        foreach ($triggers as $name => $sql) {
            if (! DB::table('sqlite_master')->where('type', 'trigger')->where('name', $name)->exists()) {
                DB::unprepared($sql);
            }
        }
    }
};
