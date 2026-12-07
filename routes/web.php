<?php

use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\CustomerOrderController;
use App\Http\Controllers\CustomerPaymentController;
use App\Http\Controllers\MidtransWebhookController;
use App\Http\Controllers\OnlineOrderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Staff\CourierController;
use App\Http\Controllers\Staff\CustomerController;
use App\Http\Controllers\Staff\OrderController;
use App\Http\Controllers\Staff\OrderPaymentController;
use App\Http\Controllers\Staff\OrderWorkflowController;
use App\Http\Controllers\Staff\ReportController;
use App\Http\Controllers\Staff\ServiceController;
use App\Http\Controllers\Staff\SummaryController;
use App\Http\Controllers\Staff\TeamController;
use App\Http\Controllers\Staff\TechnicianController;
use App\Http\Controllers\Staff\VoucherController;
use App\Http\Controllers\SwapSolePreviewController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('BerandaView', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
    ]);
});

Route::get('/preview-swapsole', [SwapSolePreviewController::class, 'index'])
    ->name('swapsole.preview');

Route::post('/chatbot', [ChatbotController::class, 'reply'])
    ->middleware('throttle:20,1,chatbot')
    ->name('chatbot.reply');

Route::post('/webhooks/midtrans', MidtransWebhookController::class)
    ->middleware('throttle:120,1,midtrans-webhook')
    ->name('webhooks.midtrans');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [SummaryController::class, 'index'])->name('dashboard');
    Route::get('/pesanan', [OrderController::class, 'index'])->name('staff.pesanan');
    Route::get('/teknisi', [TechnicianController::class, 'index'])->name('staff.teknisi');
    Route::get('/kurir', [CourierController::class, 'index'])->name('staff.kurir');
    Route::get('/voucher', [VoucherController::class, 'index'])->name('staff.voucher');
    Route::get('/pelanggan', [CustomerController::class, 'index'])->name('staff.pelanggan');
    Route::get('/staf/layanan', [ServiceController::class, 'index'])->name('staff.layanan');
    Route::get('/tim', [TeamController::class, 'index'])->name('staff.tim');
    Route::get('/laporan', [ReportController::class, 'index'])->name('staff.laporan');
    Route::get('/laporan/pesanan/export', [ReportController::class, 'exportPesanan'])->name('staff.laporan.pesanan.export');
    Route::post('/dashboard/pesanan', [OrderController::class, 'update'])->name('staff.pesanan.update');
    Route::post('/dashboard/pesanan-toko', [OrderController::class, 'storeToko'])->name('staff.pesanan-toko.store');
    Route::post('/dashboard/pesanan/item-status', [OrderWorkflowController::class, 'updateItemStatus'])->name('staff.pesanan.item.update');
    Route::post('/dashboard/pesanan/posisi', [OrderWorkflowController::class, 'updatePosition'])->name('staff.pesanan.posisi');
    Route::post('/dashboard/pesanan/retur', [OrderWorkflowController::class, 'returnToCenter'])->name('staff.pesanan.retur');
    Route::post('/dashboard/pesanan/pembayaran/tunai', [OrderPaymentController::class, 'markCashPaid'])->name('staff.pesanan.pembayaran.tunai');
    Route::post('/dashboard/pesanan/pembayaran/sinkron', [OrderPaymentController::class, 'syncMidtrans'])->name('staff.pesanan.pembayaran.sinkron');
    Route::post('/dashboard/terbit', [VoucherController::class, 'issue'])->name('staff.voucher.issue');
    Route::post('/dashboard/pakai', [VoucherController::class, 'redeem'])->name('staff.voucher.redeem');
    Route::post('/dashboard/layanan', [ServiceController::class, 'store'])->name('staff.layanan.store');
    Route::post('/dashboard/pekerja', [TeamController::class, 'storeMember'])->name('staff.tim.pekerja');
    Route::post('/dashboard/akun', [TeamController::class, 'updateAccount'])->name('staff.tim.akun');
    Route::post('/dashboard/absensi', [TeamController::class, 'storeAttendance'])->name('staff.tim.absensi');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])
        ->middleware('throttle:10,1,profile-update')->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->middleware('throttle:6,1,profile-delete')->name('profile.destroy');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/layanan', [OnlineOrderController::class, 'index'])->name('services.index');
    Route::post('/layanan/pesanan', [OnlineOrderController::class, 'store'])->name('orders.store');
    Route::get('/pesanan-saya', [CustomerOrderController::class, 'index'])->name('orders.mine');
    Route::post('/pesanan-saya/{order}/batal', [CustomerOrderController::class, 'cancel'])
        ->middleware('throttle:10,1,customer-order-cancel')
        ->name('orders.cancel');
    Route::post('/pesanan-saya/voucher', [CustomerOrderController::class, 'redeemVoucher'])
        ->middleware('throttle:10,1,customer-voucher')
        ->name('orders.voucher.redeem');
    Route::post('/pesanan-saya/{order}/bayar', [CustomerPaymentController::class, 'createToken'])
        ->middleware('throttle:15,1,customer-payment')
        ->name('orders.pay');
    Route::post('/pesanan-saya/{order}/bayar/sinkron', [CustomerPaymentController::class, 'sync'])
        ->middleware('throttle:20,1,customer-payment-sync')
        ->name('orders.pay.sync');
});

require __DIR__.'/auth.php';
