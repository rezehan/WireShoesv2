<?php

namespace App\Http\Controllers\Staff;

use App\Http\Requests\Staff\ConfirmCashPaymentRequest;
use App\Http\Requests\Staff\SyncMidtransPaymentRequest;
use App\Models\Order;
use App\Services\MidtransService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OrderPaymentController extends StaffController
{
    public function markCashPaid(ConfirmCashPaymentRequest $request, MidtransService $midtrans): RedirectResponse
    {
        $order = Order::findOrFail($request->validated('order_id'));

        $midtrans->markCashPaid($order, $request->user());

        return redirect()->route('staff.pesanan', ['id' => $order->id])
            ->with('dashboard_pesan', 'Pembayaran tunai pesanan #'.$order->nomor_pesanan.' berhasil dikonfirmasi Lunas.');
    }

    public function syncMidtrans(SyncMidtransPaymentRequest $request, MidtransService $midtrans): RedirectResponse
    {
        $order = Order::findOrFail($request->validated('order_id'));

        try {
            $payment = $midtrans->syncOrderStatus($order);
        } catch (RuntimeException $error) {
            throw ValidationException::withMessages([
                'payment' => $error->getMessage(),
            ]);
        }

        if (! $payment) {
            throw ValidationException::withMessages([
                'payment' => 'Belum ada transaksi Midtrans pada pesanan ini.',
            ]);
        }

        $freshOrder = $order->fresh();
        $pesan = $freshOrder?->status_pembayaran === Order::BAYAR_LUNAS
            ? 'Pembayaran Midtrans pesanan #'.$order->nomor_pesanan.' sudah Lunas.'
            : 'Status Midtrans pesanan #'.$order->nomor_pesanan.': '.Order::labelStatusPembayaran($freshOrder?->status_pembayaran).'.';

        return redirect()->route('staff.pesanan', ['id' => $order->id])
            ->with('dashboard_pesan', $pesan);
    }
}
