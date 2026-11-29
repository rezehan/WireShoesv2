<?php

namespace App\Http\Controllers\Staff;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Response;

class ReportController extends StaffController
{
    public function index(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->authorizeView($request, 'laporan')) {
            return $redirect;
        }

        $data = $request->validate([
            'tab' => ['sometimes', 'string', 'max:30'],
            'mulai' => ['nullable', 'date_format:Y-m-d'],
            'akhir' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mulai'],
        ]);

        $tabs = [
            'pesanan' => 'Pesanan',
            'voucher' => 'Voucher',
            'teknisi' => 'Kinerja Teknisi',
            'kurir' => 'Kinerja Kurir',
            'absensi' => 'Absensi',
        ];
        $tab = isset($tabs[$data['tab'] ?? '']) ? $data['tab'] : 'pesanan';

        $hari = CarbonImmutable::today(self::TZ);
        $mulai = $data['mulai'] ?? $hari->startOfMonth()->toDateString();
        $akhir = $data['akhir'] ?? $hari->toDateString();

        $this->pastikan($mulai <= $akhir, 'akhir', 'Tanggal akhir harus sama atau sesudah tanggal mulai.');

        $from = $this->waktuSimpan(CarbonImmutable::parse($mulai, self::TZ));
        $until = $this->waktuSimpan(CarbonImmutable::parse($akhir, self::TZ)->addDay());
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

        if (in_array($tab, ['teknisi', 'kurir'], true)) {
            $teknisi = $tab === 'teknisi';
            $aktual = $teknisi ? 'i.siap' : 'o.diantar_pada';
            $estimasi = $teknisi ? 'i.estimasi' : 'o.estimasi_antar';

            $q = $periode($this->orders(), $aktual)
                ->where('o.status', 'selesai')
                ->join('staff_members as s', 's.id', '=', $teknisi ? 'o.teknisi_id' : 'o.kurir_id')
                ->select('s.nama')
                ->selectRaw("COUNT(*) as total,
                    SUM(CASE WHEN {$aktual} <= {$estimasi} THEN 1 ELSE 0 END) as tepat,
                    SUM(CASE WHEN {$aktual} > {$estimasi} THEN 1 ELSE 0 END) as telat")
                ->groupBy('s.id', 's.nama')
                ->orderBy('s.nama')
                ->orderBy('s.id');

            $tabel = $this->tabel(
                [ucfirst($tab), 'Selesai', 'Tepat waktu', 'Terlambat', 'Tanpa estimasi'],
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
}
