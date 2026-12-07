<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class WireShoesChatbot
{
    private const TZ = 'Asia/Makassar';

    /**
     * @param  array<int, array{role: string, text: string}>  $history
     */
    public function reply(string $message, array $history = [], ?User $user = null): string
    {
        $apiKey = config('services.gemini.api_key');

        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new RuntimeException('Asisten AI belum diaktifkan. Hubungi admin untuk mengisi GEMINI_API_KEY.');
        }

        $primaryModel = config('services.gemini.model', 'gemini-flash-lite-latest');
        $primaryModel = is_string($primaryModel) && trim($primaryModel) !== ''
            ? trim($primaryModel)
            : 'gemini-flash-lite-latest';

        $fallbackModel = config('services.gemini.fallback_model');
        $models = [$primaryModel];

        if (is_string($fallbackModel) && trim($fallbackModel) !== '' && trim($fallbackModel) !== $primaryModel) {
            $models[] = trim($fallbackModel);
        }

        $contents = [];

        foreach (array_slice($history, -8) as $turn) {
            $text = trim($turn['text']);

            if ($text === '') {
                continue;
            }

            $contents[] = [
                'role' => $turn['role'] === 'model' ? 'model' : 'user',
                'parts' => [['text' => $text]],
            ];
        }

        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => trim($message)]],
        ];

        $payload = [
            'system_instruction' => [
                'parts' => [['text' => $this->buildSystemInstruction($user)]],
            ],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => 0.4,
                'maxOutputTokens' => 512,
            ],
        ];

        $lastError = null;

        foreach ($models as $index => $model) {
            $hasFallback = $index < count($models) - 1;

            try {
                $response = Http::acceptJson()
                    ->connectTimeout(5)
                    ->timeout(15)
                    ->withHeaders(['x-goog-api-key' => trim($apiKey)])
                    ->post(
                        "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent",
                        $payload,
                    );
            } catch (ConnectionException $error) {
                Log::warning('Gemini API connection failed.', [
                    'model' => $model,
                    'exception_type' => $error::class,
                ]);
                $lastError = 'Asisten AI sedang tidak dapat dihubungi. Coba lagi beberapa saat.';

                if ($hasFallback) {
                    continue;
                }

                throw new RuntimeException($lastError);
            } catch (Throwable $error) {
                Log::warning('Gemini API request error.', [
                    'model' => $model,
                    'exception_type' => $error::class,
                ]);

                throw new RuntimeException('Terjadi kendala saat menghubungi asisten AI. Coba lagi nanti.');
            }

            if (in_array($response->status(), [429, 503], true)) {
                Log::warning('Gemini API temporarily unavailable.', [
                    'model' => $model,
                    'status' => $response->status(),
                ]);
                $lastError = 'Asisten AI sedang sibuk. Tunggu sebentar lalu coba lagi.';

                if ($hasFallback) {
                    continue;
                }

                throw new RuntimeException($lastError);
            }

            if ($response->failed()) {
                Log::warning('Gemini API rejected request.', [
                    'model' => $model,
                    'status' => $response->status(),
                ]);

                throw new RuntimeException('Asisten AI belum dapat membalas sekarang. Coba lagi nanti.');
            }

            $reply = $response->json('candidates.0.content.parts.0.text');

            if (! is_string($reply) || trim($reply) === '') {
                throw new RuntimeException('Asisten AI tidak memberikan jawaban. Coba ubah pertanyaan Anda.');
            }

            return trim($reply);
        }

        throw new RuntimeException($lastError ?? 'Asisten AI belum dapat membalas sekarang. Coba lagi nanti.');
    }

    private function buildSystemInstruction(?User $user): string
    {
        $servicesText = $this->formatServicesContext();
        $ordersText = $this->formatCustomerOrdersContext($user);

        return <<<PROMPT
Kamu adalah Asisten AI resmi untuk WireShoes, toko cuci dan reparasi sepatu.
Jawablah selalu dalam Bahasa Indonesia yang ramah, ringkas, dan jelas (maksimal 2-4 kalimat atau daftar singkat bila perlu).

Aturan penting yang wajib kamu patuhi:
1. Hanya jawab pertanyaan seputar WireShoes: layanan cuci/reparasi sepatu, tarif awal, cara pemesanan, estimasi, serah terima, voucher kompensasi, dan status pesanan pelanggan yang sedang login. Jika ditanya di luar topik WireShoes, tolak dengan sopan dan arahkan kembali ke layanan WireShoes.
2. Tarif yang tercantum adalah TARIF AWAL. Jangan pernah menjanjikan harga final pasti atau jam selesai pasti, karena harga final dan estimasi selesai ditetapkan kasir setelah memeriksa kondisi fisik sepatu.
3. Jangan mengarang nomor pesanan, status, atau voucher yang tidak ada pada data di bawah.
4. Jangan pernah menuliskan path URL mentah seperti "(/layanan)", "/layanan", "(/pesanan-saya)", atau "/pesanan-saya". Cukup sebut nama menunya dengan rapi, misalnya "menu Layanan" atau "menu Pesanan Saya".

Daftar layanan aktif WireShoes saat ini:
{$servicesText}

Alur dan kebijakan WireShoes:
- Pemesanan online: pelanggan login, verifikasi email, lalu pesan melalui menu Layanan. Pelanggan juga bisa memesan langsung di toko lewat kasir.
- Serah terima: pelanggan memilih Ambil di toko atau Diantar kurir saat memesan di menu Layanan. Untuk pesanan yang diantar kurir, setelah pengerjaan selesai status berubah menjadi Sedang diantar terlebih dahulu sebelum menjadi Selesai saat sudah diterima pelanggan.
- Status pesanan online dapat dipantau di menu Pesanan Saya. Semua waktu menggunakan zona WITA.
- Pembatalan pesanan: pesanan online yang masih berstatus Menunggu diterima kasir dapat dibatalkan langsung oleh pelanggan melalui menu Pesanan Saya.
- Voucher kompensasi keterlambatan: jika pesanan selesai terlambat minimal 60 menit melewati estimasi selesai, Admin dapat menerbitkan voucher kompensasi sebesar Rp5.000 per jam keterlambatan. Voucher berstatus Terbit dapat dipakai 1 kali pada pesanan lain milik pelanggan yang sama setelah pengerjaan selesai dan sebelum serah terima (langsung dari menu Pesanan Saya atau dibantu staf), dengan syarat total pesanan tujuan minimal sebesar nilai voucher.

Konteks pelanggan saat ini:
{$ordersText}
PROMPT;
    }

    private function formatServicesContext(): string
    {
        $services = Service::aktif()->orderBy('nama')->get();

        if ($services->isEmpty()) {
            return collect(Service::LAYANAN_BAWAAN)
                ->map(fn(array $item) => sprintf(
                    '- %s: tarif awal %s, estimasi sekitar %d hari',
                    $item['nama'],
                    $this->rupiah($item['harga']),
                    $item['estimasi_hari'],
                ))
                ->implode("\n");
        }

        return $services
            ->map(function (Service $service): string {
                $desc = $service->deskripsi ? " ({$service->deskripsi})" : '';

                return sprintf(
                    '- %s: tarif awal %s, estimasi sekitar %d hari%s',
                    $service->nama,
                    $this->rupiah($service->hargaMinimum()),
                    $service->estimasi_hari,
                    $desc,
                );
            })
            ->implode("\n");
    }

    private function formatCustomerOrdersContext(?User $user): string
    {
        if ($user === null) {
            return 'Pengunjung belum login. Jika menanyakan status pesanan pribadi, sarankan untuk masuk ke akun terlebih dahulu lalu cek menu Pesanan Saya.';
        }

        if (! $user->isPelanggan()) {
            return "Pengguna login sebagai staf ({$user->role}). Bantu pertanyaan umum terkait layanan WireShoes.";
        }

        $orders = Order::query()
            ->leftJoin('vouchers as voucher_asal', 'voucher_asal.order_id', '=', 'orders.id')
            ->leftJoin('vouchers as potongan', 'potongan.dipakai_di_order_id', '=', 'orders.id')
            ->select(
                'orders.*',
                'voucher_asal.nilai as voucher_nilai',
                'voucher_asal.berlaku_sampai as voucher_berlaku_sampai',
                'voucher_asal.dipakai_pada as voucher_dipakai_pada',
                'potongan.nilai as potongan_voucher',
            )
            ->whereHas('customer', fn($query) => $query->where('user_id', $user->id))
            ->with('items.service:id,nama')
            ->orderByDesc('orders.tanggal_masuk')
            ->orderByDesc('orders.id')
            ->limit(5)
            ->get();

        if ($orders->isEmpty()) {
            return "Pelanggan login: {$user->name}. Belum memiliki pesanan di WireShoes.";
        }

        $lines = ["Pelanggan login: {$user->name}. Berikut 5 pesanan terakhir milik pelanggan ini:"];

        foreach ($orders as $order) {
            $items = $order->items;
            $layanan = $items->pluck('service.nama')->filter()->implode(', ') ?: 'Layanan WireShoes';
            $estimasi = $items->every(fn($item) => $item->estimasi_selesai !== null)
                ? $items->max('estimasi_selesai')
                : null;
            $metode = match ($order->metodeSerahTerima()) {
                'antar' => 'Diantar kurir',
                'ambil' => 'Ambil di toko',
                default => 'Belum ditetapkan',
            };
            $subtotal = (float) $order->total_harga;
            $potongan = (int) ($order->potongan_voucher ?? 0);
            $total = max(0, $subtotal - $potongan);

            $voucherInfo = '';

            if ($order->voucher_nilai !== null) {
                $batas = CarbonImmutable::parse($order->voucher_berlaku_sampai, config('app.timezone'));
                $statusVoucher = match (true) {
                    $order->voucher_dipakai_pada !== null => 'Terpakai',
                    $batas->lessThanOrEqualTo(now()) => 'Kedaluwarsa',
                    default => 'Terbit',
                };
                $voucherInfo = sprintf(
                    ' | Voucher kompensasi: %s (%s, berlaku s/d %s WITA)',
                    $this->rupiah($order->voucher_nilai),
                    $statusVoucher,
                    $batas->setTimezone(self::TZ)->format('d/m/Y H:i'),
                );
            }

            $lines[] = sprintf(
                '- #%s | Layanan: %s | Status: %s | Total: %s | Estimasi selesai: %s | Serah terima: %s%s',
                $order->nomor_pesanan,
                $layanan,
                Order::labelStatus($order->status),
                $this->rupiah($total),
                $estimasi ? CarbonImmutable::parse($estimasi, config('app.timezone'))->setTimezone(self::TZ)->format('d/m/Y H:i') . ' WITA' : 'Belum ditetapkan',
                $metode,
                $voucherInfo,
            );
        }

        return implode("\n", $lines);
    }

    private function rupiah(float|int|string $nilai): string
    {
        return 'Rp' . number_format((float) $nilai, 0, ',', '.');
    }
}
