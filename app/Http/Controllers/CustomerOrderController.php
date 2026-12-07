<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\WorkStatus;
use App\Services\MidtransService;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CustomerOrderController extends Controller
{
    public function index(Request $request, MidtransService $midtrans): Response
    {
        $user = $request->user();
        abort_unless($user->isPelanggan(), 403);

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
            ->whereHas('customer', fn ($query) => $query->where('user_id', $user->id))
            ->with(['items.service:id,nama', 'items.shoe:id,label_sepatu,urutan', 'branch:id,nama'])
            ->orderByDesc('orders.tanggal_masuk')
            ->orderByDesc('orders.id')
            ->simplePaginate(10);

        $orders->through(function (Order $order): array {
            $items = $order->items;
            $estimasi = $items->every(fn ($item) => $item->estimasi_selesai !== null)
                ? $items->max('estimasi_selesai')
                : null;

            $metode = $order->metodeSerahTerima();
            $subtotal = (float) $order->total_harga;
            $potongan = (int) ($order->potongan_voucher ?? 0);
            $totalTagihan = max(0, $subtotal - $potongan);
            $statusBayar = $order->status_pembayaran ?: Order::BAYAR_BELUM;
            $bisaPakaiVoucher = in_array($order->status, [Order::STATUS_DIANTAR, Order::STATUS_SELESAI], true)
                && $order->diambil_pada === null
                && $order->diantar_pada === null
                && $statusBayar !== Order::BAYAR_LUNAS
                && $potongan === 0;

            $sepatu = $items
                ->groupBy(fn (OrderItem $item) => $item->order_shoe_id ?: 0)
                ->map(function ($group) {
                    /** @var OrderItem $first */
                    $first = $group->first();

                    return [
                        'label' => $first->shoe?->label_sepatu ?? 'Sepatu 1',
                        'treatments' => $group->map(fn (OrderItem $item) => [
                            'id' => $item->id,
                            'nama' => $item->service?->nama ?? 'Layanan WireShoes',
                            'status' => $item->status_pengerjaan ?? OrderItem::STATUS_ANTRE,
                            'status_label' => OrderItem::labelStatusPengerjaan($item->status_pengerjaan),
                        ])->values(),
                    ];
                })
                ->values();

            $posisiLabel = match (true) {
                $order->status === Order::STATUS_DIPROSES => Order::labelPosisi($order->posisi_barang),
                $order->status === Order::STATUS_SELESAI
                    && $order->diambil_pada === null
                    && $order->diantar_pada === null => Order::labelPosisi(Order::POSISI_DI_CABANG_SIAP),
                default => null,
            };

            return [
                'id' => $order->id,
                'nomor' => $order->nomor_pesanan,
                'layanan' => $items->pluck('service.nama')->filter()->join(', '),
                'sepatu' => $sepatu,
                'cabang' => $order->branch?->nama,
                'posisi_barang' => $order->posisi_barang,
                'posisi_label' => $posisiLabel,
                'status' => $order->status,
                'subtotal' => $subtotal,
                'potongan_voucher' => $potongan,
                'bisa_pakai_voucher' => $bisaPakaiVoucher,
                'bisa_dibatalkan' => $order->status === Order::STATUS_DIPESAN && $order->diterima_pada === null,
                'status_pembayaran' => $statusBayar,
                'status_pembayaran_label' => Order::labelStatusPembayaran($statusBayar),
                'metode_pembayaran_label' => Order::labelMetodePembayaran($order->metode_pembayaran),
                'dibayar_pada' => $this->waktu($order->dibayar_pada),
                'bisa_bayar_online' => in_array($order->status, [
                    Order::STATUS_DIPROSES,
                    Order::STATUS_DIANTAR,
                    Order::STATUS_SELESAI,
                ], true)
                    && $statusBayar !== Order::BAYAR_LUNAS
                    && $totalTagihan > 0,
                'bisa_sinkron_pembayaran' => $statusBayar === Order::BAYAR_MENUNGGU,
                'voucher' => $this->voucherDiterbitkan($order),
                'total_harga' => $totalTagihan,
                'dipesan' => $this->waktu($order->tanggal_masuk),
                'diterima' => $this->waktu($order->diterima_pada),
                'estimasi_selesai' => $this->waktu($estimasi),
                'metode' => $metode,
                'estimasi_antar' => $metode === 'antar' ? $this->waktu($order->estimasi_antar) : null,
                'diantar' => $this->waktu($order->diantar_pada),
                'diambil' => $this->waktu($order->diambil_pada),
            ];
        });

        $voucherAktif = DB::table('vouchers as v')
            ->join('orders as o', 'o.id', '=', 'v.order_id')
            ->join('customers as c', 'c.id', '=', 'o.customer_id')
            ->where('c.user_id', $user->id)
            ->whereNull('v.dipakai_pada')
            ->where('v.berlaku_sampai', '>', now())
            ->orderBy('v.berlaku_sampai')
            ->get(['v.id', 'v.nilai', 'v.berlaku_sampai', 'o.nomor_pesanan'])
            ->map(fn ($v) => [
                'id' => $v->id,
                'nomor_asal' => $v->nomor_pesanan,
                'nilai' => (int) $v->nilai,
                'berlaku_sampai' => $this->waktu($v->berlaku_sampai),
            ])
            ->values();

        return Inertia::render('PesananSaya', [
            'pesanan' => $orders->items(),
            'voucherAktif' => $voucherAktif,
            'midtrans' => $midtrans->clientConfig(),
            'pesan' => $request->session()->get('order_pesan') ?? $request->session()->get('order_voucher_pesan'),
            'prev' => $orders->previousPageUrl(),
            'next' => $orders->nextPageUrl(),
        ]);
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isPelanggan(), 403);

        $nomorPesanan = DB::transaction(function () use ($order, $user): string {
            $locked = Order::query()
                ->whereKey($order->id)
                ->with('customer:id,user_id')
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless((int) $locked->customer?->user_id === (int) $user->id, 403);

            if ($locked->status !== Order::STATUS_DIPESAN || $locked->diterima_pada !== null) {
                throw ValidationException::withMessages([
                    'cancel_order_id' => 'Pesanan hanya bisa dibatalkan selama masih menunggu diterima kasir.',
                ]);
            }

            $statusDibatalkan = WorkStatus::firstOrCreate(
                ['nama' => 'Dibatalkan'],
                ['urutan' => 5],
            );

            $items = $locked->items()->lockForUpdate()->get();

            foreach ($items as $item) {
                $item->status_id = $statusDibatalkan->id;
                $item->save();

                $item->statusLogs()->create([
                    'status_id' => $statusDibatalkan->id,
                    'dicatat_oleh' => $user->id,
                ]);
            }

            $locked->status = Order::STATUS_DIBATALKAN;
            $locked->save();

            return $locked->nomor_pesanan;
        }, attempts: 3);

        return redirect()->route('orders.mine')
            ->with('order_pesan', 'Pesanan #'.$nomorPesanan.' berhasil dibatalkan.');
    }

    public function redeemVoucher(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isPelanggan(), 403);

        $data = $request->validate([
            'voucher_id' => ['required', 'integer', 'min:1'],
            'order_id' => ['required', 'integer', 'min:1'],
        ]);

        $nomorTujuan = DB::transaction(function () use ($data, $user): string {
            $voucher = DB::table('vouchers as v')
                ->join('orders as o', 'o.id', '=', 'v.order_id')
                ->join('customers as c', 'c.id', '=', 'o.customer_id')
                ->where('v.id', $data['voucher_id'])
                ->where('c.user_id', $user->id)
                ->select('v.*', 'o.customer_id', 'o.id as asal_order_id')
                ->lockForUpdate()
                ->first();

            $masihBerlaku = $voucher !== null
                && $voucher->dipakai_pada === null
                && CarbonImmutable::parse($voucher->berlaku_sampai, config('app.timezone'))->greaterThan(now());

            if (! $masihBerlaku) {
                throw ValidationException::withMessages([
                    'voucher_id' => 'Voucher tidak tersedia, sudah terpakai, atau kedaluwarsa.',
                ]);
            }

            $tujuan = Order::query()
                ->whereKey($data['order_id'])
                ->where('customer_id', $voucher->customer_id)
                ->whereKeyNot($voucher->asal_order_id)
                ->lockForUpdate()
                ->first();

            if (
                ! $tujuan
                || ! in_array($tujuan->status, [Order::STATUS_DIANTAR, Order::STATUS_SELESAI], true)
                || $tujuan->diambil_pada !== null
                || $tujuan->diantar_pada !== null
                || $tujuan->status_pembayaran === Order::BAYAR_LUNAS
            ) {
                throw ValidationException::withMessages([
                    'order_id' => 'Voucher hanya bisa dipakai pada pesanan lain milik Anda yang sudah selesai dikerjakan, belum diserahterimakan, dan belum lunas.',
                ]);
            }

            if ((float) $tujuan->total_harga < $voucher->nilai) {
                throw ValidationException::withMessages([
                    'order_id' => 'Total pesanan lebih kecil dari nilai voucher.',
                ]);
            }

            $sudahPakai = DB::table('vouchers')
                ->where('dipakai_di_order_id', $tujuan->id)
                ->lockForUpdate()
                ->exists();

            if ($sudahPakai) {
                throw ValidationException::withMessages([
                    'order_id' => 'Pesanan ini sudah memakai voucher.',
                ]);
            }

            DB::table('vouchers')
                ->where('id', $voucher->id)
                ->update([
                    'dipakai_di_order_id' => $tujuan->id,
                    'dipakai_pada' => now(),
                ]);

            return $tujuan->nomor_pesanan;
        }, attempts: 3);

        return redirect()->route('orders.mine')
            ->with('order_voucher_pesan', 'Voucher berhasil diterapkan pada pesanan #'.$nomorTujuan.'.');
    }

    private function voucherDiterbitkan(Order $order): ?array
    {
        if ($order->voucher_nilai === null) {
            return null;
        }

        $batas = CarbonImmutable::parse($order->voucher_berlaku_sampai, config('app.timezone'));

        return [
            'nilai' => (int) $order->voucher_nilai,
            'berlaku_sampai' => $this->waktu($batas),
            'status' => match (true) {
                $order->voucher_dipakai_pada !== null => 'terpakai',
                $batas->lessThanOrEqualTo(now()) => 'kedaluwarsa',
                default => 'terbit',
            },
        ];
    }

    private function waktu(DateTimeInterface|string|null $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, config('app.timezone'))
            ->setTimezone('Asia/Makassar')
            ->format('d/m/Y H:i');
    }
}
