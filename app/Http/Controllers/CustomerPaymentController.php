<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\MidtransService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CustomerPaymentController extends Controller
{
    public function createToken(Request $request, Order $order, MidtransService $midtrans): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->isPelanggan(), 403);

        $order->loadMissing('customer:id,user_id');
        abort_unless((int) $order->customer?->user_id === (int) $user->id, 403);

        try {
            $payment = $midtrans->createSnapTransaction($order, $user);

            return response()->json([
                'snap_token' => $payment->snap_token,
                'redirect_url' => $payment->redirect_url,
                'gateway_order_id' => $payment->gateway_order_id,
                'gross_amount' => $payment->gross_amount,
            ]);
        } catch (ValidationException $error) {
            return response()->json([
                'message' => collect($error->errors())->flatten()->first() ?? 'Pesanan tidak dapat dibayar.',
                'errors' => $error->errors(),
            ], 422);
        } catch (RuntimeException $error) {
            return response()->json([
                'message' => $error->getMessage(),
            ], 503);
        }
    }

    public function sync(Request $request, Order $order, MidtransService $midtrans): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->isPelanggan(), 403);

        $order->loadMissing('customer:id,user_id');
        abort_unless((int) $order->customer?->user_id === (int) $user->id, 403);

        try {
            $payment = $midtrans->syncOrderStatus($order);
        } catch (RuntimeException $error) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $error->getMessage()], 503);
            }

            return redirect()->route('orders.mine')
                ->with('order_pesan', $error->getMessage());
        }

        $freshOrder = $order->fresh();
        $message = $freshOrder?->status_pembayaran === Order::BAYAR_LUNAS
            ? 'Pembayaran pesanan #'.$order->nomor_pesanan.' telah dikonfirmasi Lunas.'
            : 'Status pembayaran pesanan #'.$order->nomor_pesanan.': '.Order::labelStatusPembayaran($freshOrder?->status_pembayaran).'.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'status_pembayaran' => $freshOrder?->status_pembayaran,
                'payment_status' => $payment?->status,
            ]);
        }

        return redirect()->route('orders.mine')->with('order_pesan', $message);
    }
}
