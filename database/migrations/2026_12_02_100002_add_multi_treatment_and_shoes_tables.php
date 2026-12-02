<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_shoes', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();

            $table->foreignId('order_id')
                ->constrained('orders')
                ->cascadeOnDelete();

            $table->unsignedSmallInteger('urutan')->default(1);
            $table->string('label_sepatu', 100);
            $table->string('warna', 50)->nullable();
            $table->text('catatan')->nullable();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['order_id', 'urutan'], 'idx_order_shoes_order');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->foreignId('order_shoe_id')
                ->nullable()
                ->after('order_id')
                ->constrained('order_shoes')
                ->nullOnDelete();

            $table->string('status_pengerjaan', 20)
                ->default('antre')
                ->after('status_id')
                ->index('idx_order_items_status_pengerjaan');

            $table->foreignId('teknisi_id')
                ->nullable()
                ->after('status_pengerjaan')
                ->constrained('staff_members')
                ->nullOnDelete();
        });

        DB::table('order_items')
            ->whereNotNull('tanggal_selesai')
            ->update(['status_pengerjaan' => 'selesai']);
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropIndex('idx_order_items_status_pengerjaan');
            $table->dropConstrainedForeignId('teknisi_id');
            $table->dropConstrainedForeignId('order_shoe_id');
            $table->dropColumn('status_pengerjaan');
        });

        Schema::dropIfExists('order_shoes');
    }
};
