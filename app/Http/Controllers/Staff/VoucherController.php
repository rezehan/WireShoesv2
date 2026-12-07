<?php

namespace App\Http\Controllers\Staff;

use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Response;

class VoucherController extends StaffController
{
    public const KOMPENSASI_PER_JAM = 5000;

    public function index(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->authorizeView($request, 'voucher')) {
            return $redirect;
        }

        $data = $request->validate([
            'tab' => ['nullable', Rule::in(['terbit', 'pakai', 'riwayat'])],
            'status' => ['nullable', Rule::in(['semua', 'terbit', 'terpakai', 'kedaluwarsa'])],
        ]);

        $statusFilter = $data['status'] ?? 'semua';

        $belum = $this->pesananLayakVoucher()
            ->whereNull('v.id')
            ->orderBy('o.id')
            ->paginate(10, ['*'], 'kompensasi')
            ->withQueryString();

        $terbitQuery = DB::table('vouchers as v')
            ->join('orders as o', 'o.id', '=', 'v.order_id')
            ->join('customers as c', 'c.id', '=', 'o.customer_id')
            ->leftJoin('orders as tujuan', 'tujuan.id', '=', 'v.dipakai_di_order_id')
            ->select(
                'v.*',
                'o.id as asal_id',
                'o.nomor_pesanan',
                'o.customer_id',
                'o.nama_pemesan',
                'c.nama as nama_pelanggan',
                'tujuan.id as tujuan_id',
                'tujuan.nomor_pesanan as nomor_tujuan',
            );

        if ($statusFilter === 'terbit') {
            $terbitQuery->whereNull('v.dipakai_pada')->where('v.berlaku_sampai', '>', now());
        } elseif ($statusFilter === 'terpakai') {
            $terbitQuery->whereNotNull('v.dipakai_pada');
        } elseif ($statusFilter === 'kedaluwarsa') {
            $terbitQuery->whereNull('v.dipakai_pada')->where('v.berlaku_sampai', '<=', now());
        }

        $terbit = $terbitQuery
            ->orderByDesc('v.id')
            ->paginate(15)
            ->withQueryString();

        $activeTab = $data['tab']
            ?? ($request->query->has('page') || $statusFilter !== 'semua'
                ? 'riwayat'
                : ($belum->total() > 0 ? 'terbit' : 'riwayat'));

        $aktifQuery = DB::table('vouchers as v')
            ->join('orders as o', 'o.id', '=', 'v.order_id')
            ->join('customers as c', 'c.id', '=', 'o.customer_id')
            ->whereNull('v.dipakai_pada')
            ->where('v.berlaku_sampai', '>', now());

        $ringkasan = [
            'perlu_terbit' => $belum->total(),
            'aktif' => (clone $aktifQuery)->count(),
            'terpakai' => DB::table('vouchers')->whereNotNull('dipakai_pada')->count(),
        ];

        $voucherAktif = (clone $aktifQuery)
            ->select(
                'v.id',
                'v.nilai',
                'v.berlaku_sampai',
                'o.id as asal_id',
                'o.nomor_pesanan',
                'o.customer_id',
                'o.nama_pemesan',
                'c.nama as nama_pelanggan',
            )
            ->orderBy('v.berlaku_sampai')
            ->limit(100)
            ->get()
            ->map(fn ($v) => [
                'id' => $v->id,
                'asal_id' => $v->asal_id,
                'nomor_asal' => $v->nomor_pesanan,
                'customer_id' => $v->customer_id,
                'pelanggan' => $v->nama_pemesan ?: $v->nama_pelanggan,
                'nilai' => (int) $v->nilai,
                'nilai_format' => $this->rupiah($v->nilai),
                'berlaku_sampai' => $this->waktu($v->berlaku_sampai),
            ])
            ->values();

        $customerIds = $voucherAktif->pluck('customer_id')->unique()->values();

        $pesananSiapPotong = $customerIds->isEmpty()
            ? collect()
            : Order::query()
                ->whereIn('customer_id', $customerIds)
                ->whereIn('status', [Order::STATUS_DIANTAR, Order::STATUS_SELESAI])
                ->where('status_pembayaran', '!=', Order::BAYAR_LUNAS)
                ->whereNull('diambil_pada')
                ->whereNull('diantar_pada')
                ->whereNotExists(function ($query): void {
                    $query->select(DB::raw(1))
                        ->from('vouchers')
                        ->whereColumn('vouchers.dipakai_di_order_id', 'orders.id');
                })
                ->with(['customer:id,nama', 'items.service:id,nama'])
                ->orderByDesc('tanggal_masuk')
                ->orderByDesc('id')
                ->limit(100)
                ->get()
                ->map(fn (Order $order) => [
                    'id' => $order->id,
                    'customer_id' => $order->customer_id,
                    'nomor_pesanan' => $order->nomor_pesanan,
                    'pelanggan' => $order->nama_pemesan ?: $order->customer?->nama,
                    'layanan' => $order->items->pluck('service.nama')->filter()->implode(', ') ?: 'Layanan WireShoes',
                    'total' => (float) $order->total_harga,
                    'total_format' => $this->rupiah($order->total_harga),
                ])
                ->values();

        return $this->renderStaff($request, 'voucher', [
            'activeTab' => $activeTab,
            'statusFilter' => $statusFilter,
            'ringkasan' => $ringkasan,
            'batasMenit' => self::BATAS_VOUCHER_MENIT,
            'tarifPerJam' => self::KOMPENSASI_PER_JAM,
            'issueUrl' => route('staff.voucher.issue'),
            'redeemUrl' => route('staff.voucher.redeem'),
            'antrean' => [
                'items' => collect($belum->items())->map(function ($o): array {
                    $jam = $this->jamTerlambat($o);
                    $nilai = $jam * self::KOMPENSASI_PER_JAM;

                    return [
                        'id' => $o->id,
                        'nomor_pesanan' => $o->nomor_pesanan,
                        'pelanggan' => $o->nama_pemesan ?: $o->nama_pelanggan,
                        'keterlambatan' => $this->durasi($o),
                        'jam_terlambat' => $jam,
                        'nilai_kompensasi' => $nilai,
                        'nilai_kompensasi_format' => $this->rupiah($nilai),
                        'estimasi' => $this->waktu($o->estimasi),
                        'siap' => $this->waktu($o->siap),
                        'url_pesanan' => route('staff.pesanan', ['id' => $o->id]),
                    ];
                })->values(),
                'prev' => $belum->previousPageUrl(),
                'next' => $belum->nextPageUrl(),
            ],
            'voucher' => [
                'items' => collect($terbit->items())->map(fn ($v) => [
                    'id' => $v->id,
                    'customer_id' => $v->customer_id,
                    'pelanggan' => $v->nama_pemesan ?: $v->nama_pelanggan,
                    'nomor_asal' => $v->nomor_pesanan,
                    'url_asal' => route('staff.pesanan', ['id' => $v->asal_id]),
                    'nilai' => (int) $v->nilai,
                    'nilai_format' => $this->rupiah($v->nilai),
                    'berlaku_sampai' => $this->waktu($v->berlaku_sampai),
                    'status' => $this->statusVoucher($v->dipakai_pada, $v->berlaku_sampai),
                    'nomor_tujuan' => $v->nomor_tujuan,
                    'url_tujuan' => $v->tujuan_id ? route('staff.pesanan', ['id' => $v->tujuan_id]) : null,
                ])->values(),
                'prev' => $terbit->previousPageUrl(),
                'next' => $terbit->nextPageUrl(),
            ],
            'voucherAktif' => $voucherAktif,
            'pesananSiapPotong' => $pesananSiapPotong,
        ], 'VoucherStaf');
    }

    public function issue(Request $request): RedirectResponse
    {
        $this->authorizeWrite($request);

        $data = $request->validate([
            'nomor' => 'required|string|max:30',
            'hari' => 'required|integer|min:1|max:3650',
        ]);

        DB::transaction(function () use ($data): void {
            $order = Order::where('nomor_pesanan', $data['nomor'])->lockForUpdate()->first();
            $this->pastikan((bool) $order, 'nomor', 'Pesanan tidak ditemukan.');

            $o = $this->pesananLayakVoucher()->where('o.id', $order->id)->first();

            $this->pastikan(
                $o !== null,
                'nomor',
                'Pesanan harus selesai dengan keterlambatan minimal '.self::BATAS_VOUCHER_MENIT.' menit.',
            );

            $this->pastikan(! $o->voucher_id, 'nomor', 'Voucher pesanan ini sudah diterbitkan.');

            $nilai = $this->jamTerlambat($o) * self::KOMPENSASI_PER_JAM;

            DB::table('vouchers')->insert([
                'order_id' => $order->id,
                'nilai' => $nilai,
                'terbit_pada' => now(),
                'berlaku_sampai' => now()->addDays((int) $data['hari']),
            ]);
        }, attempts: 3);

        return $this->redirectSaved('voucher');
    }

    public function redeem(Request $request): RedirectResponse
    {
        $this->authorizeWrite($request);

        $data = $request->validate([
            'asal' => 'required|string|max:30',
            'tujuan' => 'required|string|max:30|different:asal',
        ]);

        DB::transaction(function () use ($data): void {
            $asal = Order::where('nomor_pesanan', $data['asal'])->first();

            $voucher = $asal
                ? DB::table('vouchers')->where('order_id', $asal->id)->lockForUpdate()->first()
                : null;

            $this->pastikan(
                (bool) $voucher && $this->statusVoucher($voucher->dipakai_pada, $voucher->berlaku_sampai) === 'Terbit',
                'asal',
                'Voucher tidak tersedia, sudah terpakai, atau kedaluwarsa.',
            );

            $tujuan = Order::where('nomor_pesanan', $data['tujuan'])
                ->where('customer_id', $asal->customer_id)
                ->whereKeyNot($asal->id)
                ->lockForUpdate()
                ->first();

            $this->pastikan(
                (bool) $tujuan
                    && in_array($tujuan->status, [Order::STATUS_DIANTAR, Order::STATUS_SELESAI], true)
                    && $tujuan->status_pembayaran !== Order::BAYAR_LUNAS
                    && ! $tujuan->diambil_pada
                    && ! $tujuan->diantar_pada,
                'tujuan',
                'Pilih pesanan lain dari pelanggan yang sama, sudah selesai dikerjakan, belum lunas, dan belum diserahterimakan.',
            );

            $this->pastikan($tujuan->total_harga >= $voucher->nilai, 'tujuan', 'Total pesanan lebih kecil dari nilai voucher.');

            $this->pastikan(
                ! DB::table('vouchers')->where('dipakai_di_order_id', $tujuan->id)->lockForUpdate()->first(),
                'tujuan',
                'Pesanan tujuan sudah memakai voucher.',
            );

            DB::table('vouchers')->where('id', $voucher->id)->update([
                'dipakai_di_order_id' => $tujuan->id,
                'dipakai_pada' => now(),
            ]);
        }, attempts: 3);

        return $this->redirectSaved('voucher');
    }

    private function jamTerlambat(object $order): int
    {
        $detik = max(0, $this->lokal($order->siap)->getTimestamp() - $this->lokal($order->estimasi)->getTimestamp());

        return max(1, (int) floor($detik / 3600));
    }
}
