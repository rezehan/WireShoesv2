<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('status_pembayaran', 20)
                ->default('belum_bayar')
                ->after('metode_serah_terima');
            $table->string('metode_pembayaran', 50)
                ->nullable()
                ->after('status_pembayaran');
            $table->timestamp('dibayar_pada')
                ->nullable()
                ->after('metode_pembayaran');
            $table->foreignId('dibayar_oleh')
                ->nullable()
                ->after('dibayar_pada')
                ->constrained('users')
                ->nullOnDelete();

            $table->index('status_pembayaran', 'idx_orders_status_pembayaran');
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('gateway', 20)->default('midtrans');
            $table->string('gateway_order_id', 80)->unique();
            $table->string('transaction_id', 100)->nullable()->index();
            $table->string('snap_token', 255)->nullable();
            $table->string('redirect_url', 500)->nullable();
            $table->unsignedBigInteger('gross_amount');
            $table->string('status', 30)->default('pending');
            $table->string('transaction_status', 40)->nullable();
            $table->string('fraud_status', 30)->nullable();
            $table->string('payment_type', 50)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->json('raw_payload')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status'], 'idx_payments_order_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropForeign(['dibayar_oleh']);
            $table->dropIndex('idx_orders_status_pembayaran');
            $table->dropColumn([
                'status_pembayaran',
                'metode_pembayaran',
                'dibayar_pada',
                'dibayar_oleh',
            ]);
        });
    }
};
