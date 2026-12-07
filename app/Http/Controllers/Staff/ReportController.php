<?php

namespace App\Http\Controllers\Staff;

use App\Models\Order;
use App\Support\SimpleXlsxExporter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends StaffController
{
    public function index(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->authorizeView($request, 'laporan')) {
            return $redirect;
        }

        $validated = $request->validate([
            'tab' => ['sometimes', 'string', 'max:30'],
        ]);

        $tabs = [
            'pesanan' => 'Pesanan',
            'voucher' => 'Voucher',
            'teknisi' => 'Kinerja Teknisi',
            'kurir' => 'Kinerja Kurir',
            'absensi' => 'Absensi',
        ];
        $tab = isset($tabs[$validated['tab'] ?? '']) ? $validated['tab'] : 'pesanan';

        ['mulai' => $mulai, 'akhir' => $akhir, 'from' => $from, 'until' => $until] = $this->resolvePeriode($request);
        $periode = fn (Builder $q, string $kolom) => $q->where($kolom, '>=', $from)->where($kolom, '<', $until);

        $cards = [];
        $tabel = [];

        if ($tab === 'pesanan') {
            $q = $periode($this->orders(), 'o.tanggal_masuk');

            $cards = [
                'Pesanan masuk' => (clone $q)->count(),
                'Selesai tepat waktu' => (clone $q)->where('o.status', 'selesai')->whereColumn('i.siap', '<=', 'i.estimasi')->count(),
                'Selesai terlambat' => (clone $q)->where('o.status', 'selesai')->whereColumn('i.siap', '>', 'i.estimasi')->count(),
            ];

            $tabel = $this->daftarPesanan($q->orderByDesc('o.tanggal_masuk')->orderByDesc('o.id')->paginate(15));
        }

        if ($tab === 'voucher') {
            $vouchers = DB::table('vouchers');
            $terbit = $periode(clone $vouchers, 'terbit_pada');
            $pakai = $periode(clone $vouchers, 'dipakai_pada');

            $kedaluwarsa = $periode(clone $vouchers, 'berlaku_sampai')
                ->whereNull('dipakai_pada')
                ->where('berlaku_sampai', '<=', now());

            $cards = [
                'Voucher diterbitkan' => $terbit->count(),
                'Nilai diterbitkan' => $this->rupiah($terbit->sum('nilai')),
                'Voucher dipakai' => $pakai->count(),
                'Nilai dipakai' => $this->rupiah($pakai->sum('nilai')),
                'Voucher kedaluwarsa tanpa dipakai' => $kedaluwarsa->count(),
            ];
        }

        if ($tab === 'teknisi') {
            $q = DB::table('order_items as oi')
                ->join('orders as o', 'o.id', '=', 'oi.order_id')
                ->join('staff_members as s', 's.id', '=', DB::raw('COALESCE(oi.teknisi_id, o.teknisi_id)'))
                ->where('o.status', Order::STATUS_SELESAI)
                ->whereNotNull('oi.tanggal_selesai')
                ->where('oi.tanggal_selesai', '>=', $from)
                ->where('oi.tanggal_selesai', '<', $until)
                ->select('s.nama')
                ->selectRaw('COUNT(*) as total,
                    SUM(CASE WHEN oi.estimasi_selesai IS NOT NULL AND oi.tanggal_selesai <= oi.estimasi_selesai THEN 1 ELSE 0 END) as tepat,
                    SUM(CASE WHEN oi.estimasi_selesai IS NOT NULL AND oi.tanggal_selesai > oi.estimasi_selesai THEN 1 ELSE 0 END) as telat')
                ->groupBy('s.id', 's.nama')
                ->orderBy('s.nama')
                ->orderBy('s.id');

            $tabel = $this->tabel(
                ['Teknisi', 'Selesai', 'Tepat waktu', 'Terlambat', 'Tanpa estimasi'],
                $q->paginate(15),
                fn ($s) => $this->row([$s->nama, $s->total, $s->tepat, $s->telat, $s->total - $s->tepat - $s->telat]),
            );
        }

        if ($tab === 'kurir') {
            $aktual = 'o.diantar_pada';
            $estimasi = 'o.estimasi_antar';

            $q = $periode($this->orders(), $aktual)
                ->where('o.status', 'selesai')
                ->join('staff_members as s', 's.id', '=', 'o.kurir_id')
                ->select('s.nama')
                ->selectRaw("COUNT(*) as total,
                    SUM(CASE WHEN {$aktual} <= {$estimasi} THEN 1 ELSE 0 END) as tepat,
                    SUM(CASE WHEN {$aktual} > {$estimasi} THEN 1 ELSE 0 END) as telat")
                ->groupBy('s.id', 's.nama')
                ->orderBy('s.nama')
                ->orderBy('s.id');

            $tabel = $this->tabel(
                ['Kurir', 'Selesai', 'Tepat waktu', 'Terlambat', 'Tanpa estimasi'],
                $q->paginate(15),
                fn ($s) => $this->row([$s->nama, $s->total, $s->tepat, $s->telat, $s->total - $s->tepat - $s->telat]),
            );
        }

        if ($tab === 'absensi') {
            $q = DB::table('staff_attendances as a')
                ->join('staff_members as s', 's.id', '=', 'a.staff_member_id')
                ->whereBetween('a.tanggal', [$mulai, $akhir])
                ->select('s.nama', 's.jabatan')
                ->selectRaw("SUM(CASE WHEN a.status = 'hadir' THEN 1 ELSE 0 END) as hadir,
                    SUM(CASE WHEN a.status = 'izin' THEN 1 ELSE 0 END) as izin,
                    SUM(CASE WHEN a.status = 'sakit' THEN 1 ELSE 0 END) as sakit,
                    SUM(CASE WHEN a.status = 'alpa' THEN 1 ELSE 0 END) as alpa")
                ->groupBy('s.id', 's.nama', 's.jabatan')
                ->orderBy('s.nama')
                ->orderBy('s.id');

            $tabel = $this->tabel(
                ['Pekerja', 'Jabatan', 'Hadir', 'Izin', 'Sakit', 'Alpa'],
                $q->paginate(15),
                fn ($s) => $this->row([$s->nama, ucfirst($s->jabatan), $s->hadir, $s->izin, $s->sakit, $s->alpa]),
            );
        }

        return $this->renderStaff($request, 'laporan', [
            'tabs' => $tabs,
            'tab' => $tab,
            'cards' => $cards,
            ...$tabel,
            'filters' => [
                $this->field('mulai', 'Mulai (WITA)', $mulai, 'date'),
                $this->field('akhir', 'Sampai (WITA)', $akhir, 'date'),
            ],
        ]);
    }

    public function exportPesanan(Request $request, SimpleXlsxExporter $exporter): BinaryFileResponse|RedirectResponse
    {
        if ($redirect = $this->authorizeView($request, 'laporan')) {
            return $redirect;
        }

        ['mulai' => $mulai, 'akhir' => $akhir, 'from' => $from, 'until' => $until] = $this->resolvePeriode($request);

        $orders = $this->orders()
            ->where('o.tanggal_masuk', '>=', $from)
            ->where('o.tanggal_masuk', '<', $until)
            ->orderByDesc('o.tanggal_masuk')
            ->orderByDesc('o.id')
            ->get();

        $itemsByOrder = $orders->isEmpty()
            ? collect()
            : DB::table('order_items as oi')
                ->join('services as s', 's.id', '=', 'oi.service_id')
                ->whereIn('oi.order_id', $orders->pluck('id'))
                ->orderBy('oi.id')
                ->get(['oi.order_id', 'oi.harga', 's.nama'])
                ->groupBy('order_id');

        $total = $orders->count();
        $tepatWaktu = $orders->filter(
            fn ($o) => $o->status === Order::STATUS_SELESAI
                && $o->siap !== null
                && $o->estimasi !== null
                && $o->siap <= $o->estimasi,
        )->count();
        $terlambat = $orders->filter(
            fn ($o) => $o->status === Order::STATUS_SELESAI
                && $o->siap !== null
                && $o->estimasi !== null
                && $o->siap > $o->estimasi,
        )->count();

        $mulaiLabel = CarbonImmutable::parse($mulai, self::TZ)->format('d/m/Y');
        $akhirLabel = CarbonImmutable::parse($akhir, self::TZ)->format('d/m/Y');
        $subtitle = sprintf(
            'Periode: %s s/d %s (WITA) | Pesanan masuk: %d | Selesai tepat waktu: %d | Selesai terlambat: %d',
            $mulaiLabel,
            $akhirLabel,
            $total,
            $tepatWaktu,
            $terlambat,
        );

        $headers = [
            'No',
            'Nomor Pesanan',
            'Tanggal Masuk (WITA)',
            'Pelanggan',
            'Nomor HP',
            'Sumber',
            'Layanan',
            'Cara Serah Terima',
            'Status',
            'Estimasi Selesai (WITA)',
            'Aktual Siap (WITA)',
            'Terlambat',
            'Subtotal (Rp)',
            'Potongan Voucher (Rp)',
            'Total Akhir (Rp)',
        ];

        $rows = [];

        foreach ($orders->values() as $index => $o) {
            $orderItems = $itemsByOrder->get($o->id, collect());
            $layanan = $orderItems->pluck('nama')->filter()->implode(', ');
            $subtotal = (float) $orderItems->sum('harga');
            $potongan = (float) ($o->potongan_voucher ?? 0);
            $totalAkhir = max(0.0, $subtotal - $potongan);

            $metode = $o->metode_serah_terima ?? match (true) {
                $o->diantar_pada !== null => 'antar',
                $o->diambil_pada !== null => 'ambil',
                default => null,
            };

            $labelMetode = match ($metode) {
                'antar' => 'Diantar kurir',
                'ambil' => 'Ambil di toko',
                default => 'Belum ditetapkan',
            };

            $rows[] = [
                $index + 1,
                (string) $o->nomor_pesanan,
                $this->waktu($o->tanggal_masuk),
                (string) ($o->nama_pemesan ?: $o->nama_pelanggan),
                (string) ($o->no_telepon_pemesan ?: $o->no_telepon_pelanggan),
                ucfirst((string) $o->sumber),
                $layanan !== '' ? $layanan : '—',
                $labelMetode,
                Order::labelStatus((string) $o->status),
                $this->waktu($o->estimasi),
                $this->waktu($o->siap),
                $this->durasi($o),
                round($subtotal, 2),
                round($potongan, 2),
                round($totalAkhir, 2),
            ];
        }

        $filePath = $exporter->createFile(
            'Laporan Pesanan',
            'Laporan Pesanan WireShoes',
            $subtitle,
            $headers,
            $rows,
            [12, 13, 14],
        );

        $fileName = sprintf('laporan-pesanan-%s-sd-%s.xlsx', $mulai, $akhir);

        return response()->download($filePath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ])->deleteFileAfterSend(true);
    }

    /**
     * @return array{mulai: string, akhir: string, from: string, until: string}
     */
    private function resolvePeriode(Request $request): array
    {
        $data = $request->validate([
            'mulai' => ['nullable', 'date_format:Y-m-d'],
            'akhir' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mulai'],
        ]);

        $hari = CarbonImmutable::today(self::TZ);
        $mulai = $data['mulai'] ?? $hari->startOfMonth()->toDateString();
        $akhir = $data['akhir'] ?? $hari->toDateString();

        $this->pastikan($mulai <= $akhir, 'akhir', 'Tanggal akhir harus sama atau sesudah tanggal mulai.');

        return [
            'mulai' => $mulai,
            'akhir' => $akhir,
            'from' => $this->waktuSimpan(CarbonImmutable::parse($mulai, self::TZ)),
            'until' => $this->waktuSimpan(CarbonImmutable::parse($akhir, self::TZ)->addDay()),
        ];
    }
}
