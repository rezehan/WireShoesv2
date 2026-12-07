<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class MidtransService
{
    public function isConfigured(): bool
    {
        return filled(config('services.midtrans.server_key'))
            && filled(config('services.midtrans.client_key'));
    }

    /**
     * @return array{configured: bool, clientKey: ?string, snapUrl: string, isProduction: bool}
     */
    public function clientConfig(): array
    {
        $isProduction = (bool) config('services.midtrans.is_production', false);

        return [
            'configured' => $this->isConfigured(),
            'clientKey' => config('services.midtrans.client_key') ?: null,
            'snapUrl' => $isProduction
                ? 'https://app.midtrans.com/snap/snap.js'
                : 'https://app.sandbox.midtrans.com/snap/snap.js',
            'isProduction' => $isProduction,
        ];
    }

    public function payableAmount(Order $order): int
    {
        $subtotal = (float) $order->total_harga;
        $potongan = (int) (DB::table('vouchers')
            ->where('dipakai_di_order_id', $order->id)
            ->value('nilai') ?? 0);

        return max(0, (int) round($subtotal - $potongan));
    }

    public function createSnapTransaction(Order $order, User $actor): Payment
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Konfigurasi Midtrans belum lengkap di .env (MIDTRANS_SERVER_KEY & MIDTRANS_CLIENT_KEY).');
        }

        return DB::transaction(function () use ($order, $actor): Payment {
            $lockedOrder = Order::query()
                ->with(['items.service', 'items.shoe', 'customer.user'])
                ->lockForUpdate()
                ->findOrFail($order->id);

            $this->ensureOrderPayable($lockedOrder);

            $amount = $this->payableAmount($lockedOrder);

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'payment' => 'Total tagihan pesanan adalah Rp0 sehingga tidak memerlukan pembayaran online.',
                ]);
            }

            $existingPending = Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->where('gateway', Payment::GATEWAY_MIDTRANS)
                ->where('status', Payment::STATUS_PENDING)
                ->where('gross_amount', $amount)
                ->whereNotNull('snap_token')
                ->where(function ($query): void {
                    $query->whereNull('expired_at')->orWhere('expired_at', '>', now());
                })
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($existingPending) {
                if ($lockedOrder->status_pembayaran !== Order::BAYAR_MENUNGGU) {
                    $lockedOrder->status_pembayaran = Order::BAYAR_MENUNGGU;
                    $lockedOrder->save();
                }

                return $existingPending;
            }

            Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->where('gateway', Payment::GATEWAY_MIDTRANS)
                ->where('status', Payment::STATUS_PENDING)
                ->update(['status' => Payment::STATUS_CANCELLED]);

            $gatewayOrderId = $this->generateGatewayOrderId($lockedOrder);
            $payload = $this->buildSnapPayload($lockedOrder, $gatewayOrderId, $amount, $actor);

            $response = Http::withBasicAuth((string) config('services.midtrans.server_key'), '')
                ->acceptJson()
                ->asJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->post($this->snapApiBaseUrl().'/snap/v1/transactions', $payload);

            if (! $response->successful()) {
                $message = $response->json('error_messages.0')
                    ?? $response->json('status_message')
                    ?? 'Gagal membuat sesi pembayaran Midtrans.';

                throw new RuntimeException((string) $message);
            }

            $body = $response->json();
            $snapToken = $body['token'] ?? null;
            $redirectUrl = $body['redirect_url'] ?? null;

            if (! $snapToken) {
                throw new RuntimeException('Midtrans tidak mengembalikan Snap token.');
            }

            $payment = Payment::create([
                'order_id' => $lockedOrder->id,
                'gateway' => Payment::GATEWAY_MIDTRANS,
                'gateway_order_id' => $gatewayOrderId,
                'snap_token' => $snapToken,
                'redirect_url' => $redirectUrl,
                'gross_amount' => $amount,
                'status' => Payment::STATUS_PENDING,
                'transaction_status' => 'pending',
                'expired_at' => now()->addHours(24),
                'dicatat_oleh' => $actor->id,
                'raw_payload' => is_array($body) ? $body : null,
            ]);

            $lockedOrder->status_pembayaran = Order::BAYAR_MENUNGGU;
            $lockedOrder->save();

            return $payment;
        }, attempts: 3);
    }

    public function verifySignature(
        string $orderId,
        string $statusCode,
        string $grossAmount,
        string $signatureKey,
    ): bool {
        $serverKey = (string) config('services.midtrans.server_key');

        if ($serverKey === '' || $signatureKey === '') {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expected, $signatureKey);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handleWebhook(array $payload): Payment
    {
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signatureKey = (string) ($payload['signature_key'] ?? '');
        $transactionStatus = (string) ($payload['transaction_status'] ?? '');

        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $signatureKey === '' || $transactionStatus === '') {
            throw ValidationException::withMessages([
                'payload' => 'Payload webhook Midtrans tidak lengkap.',
            ]);
        }

        if (! $this->verifySignature($orderId, $statusCode, $grossAmount, $signatureKey)) {
            throw new AuthorizationException('Signature Midtrans tidak valid.');
        }

        return DB::transaction(function () use ($orderId, $grossAmount, $payload): Payment {
            $payment = Payment::query()
                ->where('gateway_order_id', $orderId)
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                throw (new ModelNotFoundException)->setModel(Payment::class, [$orderId]);
            }

            if ((int) round((float) $grossAmount) !== (int) $payment->gross_amount) {
                throw ValidationException::withMessages([
                    'gross_amount' => 'Nominal pembayaran webhook tidak sesuai dengan tagihan.',
                ]);
            }

            return $this->applyMidtransStatus($payment, $payload);
        }, attempts: 3);
    }

    public function syncOrderStatus(Order $order): ?Payment
    {
        $latest = Payment::query()
            ->where('order_id', $order->id)
            ->where('gateway', Payment::GATEWAY_MIDTRANS)
            ->orderByDesc('id')
            ->first();

        if (! $latest) {
            return null;
        }

        if ($latest->status === Payment::STATUS_PAID) {
            return $latest;
        }

        if (! $this->isConfigured()) {
            throw new RuntimeException('Konfigurasi Midtrans belum lengkap di .env.');
        }

        $response = Http::withBasicAuth((string) config('services.midtrans.server_key'), '')
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(15)
            ->get($this->coreApiBaseUrl().'/v2/'.$latest->gateway_order_id.'/status');

        if ($response->status() === 404) {
            return $latest;
        }

        if (! $response->successful()) {
            $message = $response->json('status_message') ?? 'Gagal memeriksa status transaksi Midtrans.';
            throw new RuntimeException((string) $message);
        }

        $payload = $response->json();

        if (! is_array($payload) || empty($payload['transaction_status'])) {
            return $latest;
        }

        return DB::transaction(function () use ($latest, $payload): Payment {
            $locked = Payment::query()->lockForUpdate()->findOrFail($latest->id);

            return $this->applyMidtransStatus($locked, $payload);
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function applyMidtransStatus(Payment $payment, array $payload): Payment
    {
        $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);

        if ($payment->status === Payment::STATUS_PAID || $order->status_pembayaran === Order::BAYAR_LUNAS) {
            return $payment;
        }

        $transactionStatus = strtolower((string) ($payload['transaction_status'] ?? 'pending'));
        $fraudStatus = isset($payload['fraud_status']) ? strtolower((string) $payload['fraud_status']) : null;
        $paymentType = isset($payload['payment_type']) ? (string) $payload['payment_type'] : $payment->payment_type;

        $payment->transaction_id = $payload['transaction_id'] ?? $payment->transaction_id;
        $payment->transaction_status = $transactionStatus;
        $payment->fraud_status = $fraudStatus;
        $payment->payment_type = $paymentType;
        $payment->raw_payload = $payload;

        if ($transactionStatus === 'settlement'
            || ($transactionStatus === 'capture' && ($fraudStatus === null || $fraudStatus === '' || $fraudStatus === 'accept'))
        ) {
            $paidAt = now();
            $payment->status = Payment::STATUS_PAID;
            $payment->paid_at = $paidAt;
            $payment->save();

            $order->status_pembayaran = Order::BAYAR_LUNAS;
            $order->metode_pembayaran = $paymentType ?: 'midtrans';
            $order->dibayar_pada = $paidAt;
            $order->save();

            return $payment;
        }

        if ($transactionStatus === 'pending'
            || ($transactionStatus === 'capture' && $fraudStatus === 'challenge')
        ) {
            $payment->status = Payment::STATUS_PENDING;
            $payment->save();

            $order->status_pembayaran = Order::BAYAR_MENUNGGU;
            $order->save();

            return $payment;
        }

        if ($transactionStatus === 'expire') {
            $payment->status = Payment::STATUS_EXPIRED;
            $payment->save();

            $order->status_pembayaran = Order::BAYAR_KADALUARSA;
            $order->save();

            return $payment;
        }

        if (in_array($transactionStatus, ['cancel', 'deny', 'failure'], true)) {
            $payment->status = $transactionStatus === 'cancel'
                ? Payment::STATUS_CANCELLED
                : Payment::STATUS_FAILED;
            $payment->save();

            $order->status_pembayaran = Order::BAYAR_GAGAL;
            $order->save();

            return $payment;
        }

        $payment->save();

        return $payment;
    }

    public function markCashPaid(Order $order, User $staff): Payment
    {
        return DB::transaction(function () use ($order, $staff): Payment {
            $lockedOrder = Order::query()->with('items')->lockForUpdate()->findOrFail($order->id);

            $this->ensureOrderPayable($lockedOrder);

            $amount = $this->payableAmount($lockedOrder);

            Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->where('gateway', Payment::GATEWAY_MIDTRANS)
                ->where('status', Payment::STATUS_PENDING)
                ->update(['status' => Payment::STATUS_CANCELLED]);

            $now = now();

            $payment = Payment::create([
                'order_id' => $lockedOrder->id,
                'gateway' => Payment::GATEWAY_TUNAI,
                'gateway_order_id' => 'CASH-'.$lockedOrder->nomor_pesanan.'-'.Str::upper(Str::random(6)),
                'gross_amount' => $amount,
                'status' => Payment::STATUS_PAID,
                'transaction_status' => 'settlement',
                'payment_type' => 'tunai',
                'paid_at' => $now,
                'dicatat_oleh' => $staff->id,
            ]);

            $lockedOrder->status_pembayaran = Order::BAYAR_LUNAS;
            $lockedOrder->metode_pembayaran = 'tunai';
            $lockedOrder->dibayar_pada = $now;
            $lockedOrder->dibayar_oleh = $staff->id;
            $lockedOrder->save();

            return $payment;
        }, attempts: 3);
    }

    private function ensureOrderPayable(Order $order): void
    {
        if (in_array($order->status, [Order::STATUS_DIPESAN, Order::STATUS_DIBATALKAN], true)) {
            throw ValidationException::withMessages([
                'payment' => 'Pembayaran hanya tersedia untuk pesanan yang sudah diterima kasir dan tidak dibatalkan.',
            ]);
        }

        if ($order->status_pembayaran === Order::BAYAR_LUNAS) {
            throw ValidationException::withMessages([
                'payment' => 'Pesanan ini sudah berstatus Lunas.',
            ]);
        }
    }

    private function generateGatewayOrderId(Order $order): string
    {
        return 'WS-'.$order->nomor_pesanan.'-'.Str::upper(Str::random(6));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSnapPayload(Order $order, string $gatewayOrderId, int $amount, User $actor): array
    {
        $itemDetails = [];
        $itemsSum = 0;

        foreach ($order->items as $item) {
            $price = (int) round((float) $item->harga);
            $shoeLabel = $item->shoe?->label_sepatu ?? 'Sepatu';
            $serviceName = $item->service?->nama ?? 'Layanan';

            $itemDetails[] = [
                'id' => 'ITEM-'.$item->id,
                'price' => $price,
                'quantity' => 1,
                'name' => Str::limit($shoeLabel.' - '.$serviceName, 50, ''),
            ];
            $itemsSum += $price;
        }

        $diff = $amount - $itemsSum;

        if ($diff < 0) {
            $itemDetails[] = [
                'id' => 'VOUCHER',
                'price' => $diff,
                'quantity' => 1,
                'name' => 'Potongan Voucher Kompensasi',
            ];
        } elseif ($diff > 0) {
            $itemDetails[] = [
                'id' => 'ADJUSTMENT',
                'price' => $diff,
                'quantity' => 1,
                'name' => 'Penyesuaian Tagihan',
            ];
        }

        $customerName = $order->nama_pemesan ?: $order->customer?->nama ?: $actor->name;
        $customerEmail = $order->customer?->user?->email ?: $actor->email;
        $customerPhone = $order->no_telepon_pemesan ?: $order->customer?->no_telepon;

        return [
            'transaction_details' => [
                'order_id' => $gatewayOrderId,
                'gross_amount' => $amount,
            ],
            'item_details' => $itemDetails,
            'customer_details' => array_filter([
                'first_name' => Str::limit((string) $customerName, 50, ''),
                'email' => $customerEmail,
                'phone' => $customerPhone,
            ]),
            'expiry' => [
                'unit' => 'hours',
                'duration' => 24,
            ],
        ];
    }

    private function snapApiBaseUrl(): string
    {
        return config('services.midtrans.is_production')
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';
    }

    private function coreApiBaseUrl(): string
    {
        return config('services.midtrans.is_production')
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }
}
