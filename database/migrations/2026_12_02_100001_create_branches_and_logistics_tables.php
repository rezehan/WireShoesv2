<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->string('kode', 20)->unique('uq_branches_kode');
            $table->string('nama', 100);
            $table->text('alamat')->nullable();
            $table->boolean('is_pusat')->default(false);
            $table->boolean('aktif')->default(true);

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });

        if (DB::getDriverName() === 'sqlite') {
            Schema::table('users', function (Blueprint $table): void {
                $table->enum('role', [
                    'admin',
                    'kasir',
                    'teknisi',
                    'kurir',
                    'pelanggan',
                ])->default('pelanggan')->change();
            });
        } else {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'kasir', 'teknisi', 'kurir', 'pelanggan') NOT NULL DEFAULT 'pelanggan'");
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('branch_id')
                ->nullable()
                ->constrained('branches')
                ->nullOnDelete();
        });

        $this->ubahOrders(function (Blueprint $table): void {
            $table->foreignId('branch_id')
                ->nullable()
                ->constrained('branches')
                ->nullOnDelete();

            $table->string('posisi_barang', 30)
                ->default('di_cabang_masuk')
                ->index('idx_orders_posisi_barang');
        });

        Schema::create('order_location_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();

            $table->foreignId('order_id')
                ->constrained('orders')
                ->cascadeOnDelete();

            $table->string('posisi_dari', 30)->nullable();
            $table->string('posisi_ke', 30);
            $table->string('aksi', 50)->nullable();

            $table->foreignId('dilakukan_oleh')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('kurir_id')
                ->nullable()
                ->constrained('staff_members')
                ->nullOnDelete();

            $table->string('catatan', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'created_at'], 'idx_location_logs_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_location_logs');

        $this->ubahOrders(function (Blueprint $table): void {
            $table->dropIndex('idx_orders_posisi_barang');
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn('posisi_barang');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('branch_id');
        });

        DB::table('users')
            ->whereIn('role', ['teknisi', 'kurir'])
            ->update(['role' => 'kasir']);

        if (DB::getDriverName() === 'sqlite') {
            Schema::table('users', function (Blueprint $table): void {
                $table->enum('role', [
                    'admin',
                    'kasir',
                    'pelanggan',
                ])->default('pelanggan')->change();
            });
        } else {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'kasir', 'pelanggan') NOT NULL DEFAULT 'pelanggan'");
        }

        Schema::dropIfExists('branches');
    }

    private function ubahOrders(Closure $changes): void
    {
        $triggers = DB::getDriverName() === 'sqlite'
            ? DB::table('sqlite_master')->where('type', 'trigger')->where('tbl_name', 'orders')->pluck('sql', 'name')
            : [];

        Schema::table('orders', $changes);

        foreach ($triggers as $name => $sql) {
            if (! DB::table('sqlite_master')->where('type', 'trigger')->where('name', $name)->exists()) {
                DB::unprepared($sql);
            }
        }
    }
};
