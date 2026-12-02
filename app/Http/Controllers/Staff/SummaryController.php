<?php

namespace App\Http\Controllers\Staff;

use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Response;

class SummaryController extends StaffController
{
    public function index(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->authorizeView($request, 'ringkasan')) {
            return $redirect;
        }

        if ($request->query->has('bagian')) {
            $data = $request->validate([
                'bagian' => ['required', Rule::in(array_keys(self::MENU))],
            ]);

            $menu = $this->menuFor($request->user());
            abort_unless(isset($menu[$data['bagian']]), 403);

            return redirect()->route($this->ruteBagian($data['bagian']), $request->except('bagian'));
        }

        $data = $request->validate([
            'bulan' => ['nullable', 'date_format:Y-m'],
        ]);

        $user = $request->user();
        $hariIni = CarbonImmutable::today(self::TZ);
        $sekarangWita = CarbonImmutable::now(self::TZ);
        $sekarangSql = $this->waktuSimpan($sekarangWita);
        $batasEnamJamSql = $this->waktuSimpan($sekarangWita->addHours(self::BATAS_MENDEKATI_DEADLINE_JAM));

        $bulanAktif = isset($data['bulan'])
            ? CarbonImmutable::createFromFormat('!Y-m', $data['bulan'], self::TZ)
            : $hariIni->startOfMonth();

        $aktif = $this->orders()->whereIn('o.status', [
            Order::STATUS_DIPESAN,
            Order::STATUS_DIPROSES,
            Order::STATUS_DIANTAR,
        ]);

        $terlambat = (clone $aktif)->where(function (Builder $query) use ($sekarangSql): void {
            $query
                ->where(fn (Builder $q) => $q
                    ->whereIn('o.status', [Order::STATUS_DIPESAN, Order::STATUS_DIPROSES])
                    ->where('i.estimasi', '<', $sekarangSql))
                ->orWhere(fn (Builder $q) => $q
                    ->where('o.status', Order::STATUS_DIANTAR)
                    ->whereNotNull('o.estimasi_antar')
                    ->where('o.estimasi_antar', '<', $sekarangSql));
        });

        $mendekatiDeadline = (clone $aktif)
            ->whereNotNull('i.estimasi')
            ->where('i.estimasi', '>=', $sekarangSql)
            ->where('i.estimasi', '<=', $batasEnamJamSql);

        $mepetDiPusat = (clone $aktif)
            ->whereNotNull('i.estimasi')
            ->where('i.estimasi', '<=', $batasEnamJamSql)
            ->where('o.posisi_barang', Order::POSISI_DI_PUSAT);

        $cards = [
            'Pesanan belum selesai' => (clone $aktif)->count(),
            'Pesanan aktif lewat estimasi' => $terlambat->count(),
            'Pesanan mendekati deadline' => $mendekatiDeadline->count(),
            'Pesanan mepet deadline di pusat' => $mepetDiPusat->count(),
        ];

        if ($user->isAdmin()) {
            $cards['Voucher perlu diterbitkan'] = $this->pesananLayakVoucher()
                ->whereNull('v.id')
                ->count();
        }

        return $this->renderStaff($request, 'ringkasan', [
            'cards' => $cards,
            ...$this->daftarPesanan((clone $aktif)->orderBy('o.tanggal_masuk')->orderBy('o.id')->paginate(15)),
            'statistikPesanan' => $this->statistikPesanan($bulanAktif),
            'bulanStatistik' => $bulanAktif->format('Y-m'),
            'pilihanBulan' => $this->pilihanBulan($hariIni, $bulanAktif),
        ]);
    }

    /**
     * @return array<int, array{tanggal: string, online: int, toko: int}>
     */
    private function statistikPesanan(CarbonImmutable $bulan): array
    {
        $awal = $bulan->startOfMonth();
        $akhir = $awal->addMonth();

        $jumlah = [];
        $rows = DB::table('orders')
            ->select('sumber', 'tanggal_masuk')
            ->where('tanggal_masuk', '>=', $this->waktuSimpan($awal))
            ->where('tanggal_masuk', '<', $this->waktuSimpan($akhir))
            ->get();

        foreach ($rows as $row) {
            $tgl = $this->lokal($row->tanggal_masuk)->toDateString();
            $jumlah[$tgl][$row->sumber] = ($jumlah[$tgl][$row->sumber] ?? 0) + 1;
        }

        $hasil = [];

        for ($i = 0; $i < $awal->daysInMonth; $i++) {
            $tgl = $awal->addDays($i)->toDateString();
            $hasil[] = [
                'tanggal' => $tgl,
                'online' => $jumlah[$tgl][Order::SUMBER_ONLINE] ?? 0,
                'toko' => $jumlah[$tgl][Order::SUMBER_TOKO] ?? 0,
            ];
        }

        return $hasil;
    }

    /**
     * @return array<string, string>
     */
    private function pilihanBulan(CarbonImmutable $hariIni, CarbonImmutable $bulanAktif): array
    {
        $namaBulan = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        $pilihan = [];
        $bulanIni = $hariIni->startOfMonth();

        for ($i = 0; $i < 12; $i++) {
            $b = $bulanIni->subMonths($i);
            $pilihan[$b->format('Y-m')] = $namaBulan[$b->month].' '.$b->year;
        }

        $kunciAktif = $bulanAktif->format('Y-m');

        if (! isset($pilihan[$kunciAktif])) {
            $pilihan[$kunciAktif] = $namaBulan[$bulanAktif->month].' '.$bulanAktif->year;
        }

        return $pilihan;
    }
}
