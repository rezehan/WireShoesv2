<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

abstract class StaffController extends Controller
{
    protected const TZ = 'Asia/Makassar';

    protected const BATAS_VOUCHER_MENIT = 60;

    protected const MENU = [
        'ringkasan' => 'Ringkasan',
        'pesanan' => 'Pesanan',
        'voucher' => 'Voucher',
        'pelanggan' => 'Pelanggan',
        'layanan' => 'Layanan',
        'tim' => 'Tim',
        'laporan' => 'Laporan',
    ];

    protected function authorizeView(Request $request, string $bagian): ?RedirectResponse
    {
        $user = $request->user();

        if (! $user->isStaf()) {
            return redirect('/');
        }

        if (! $user->hasVerifiedEmail()) {
            abort_if($request->expectsJson(), 403, 'Email belum terverifikasi.');

            return redirect()->guest(route('verification.notice'));
        }

        $menu = $this->menuFor($user);
        abort_unless(isset($menu[$bagian]), 403);

        return null;
    }

    protected function authorizeWrite(Request $request, bool $adminOnly = true): void
    {
        $user = $request->user();

        abort_unless($user->isStaf() && $user->hasVerifiedEmail(), 403);
        abort_if($adminOnly && ! $user->isAdmin(), 403);
    }

    /**
     * @return array<string, string>
     */
    protected function menuFor(User $user): array
    {
        return $user->isAdmin() ? self::MENU : array_slice(self::MENU, 0, 2, true);
    }

    /**
     * @param  array<string, mixed>  $isi
     */
    protected function renderStaff(
        Request $request,
        string $bagian,
        array $isi,
        string $page = 'Dashboard',
    ): Response {
        $menu = $this->menuFor($request->user());

        return Inertia::render($page, [
            'menu' => $menu,
            'bagian' => $bagian,
            'judul' => $menu[$bagian],
            'pesan' => $request->session()->get('dashboard_pesan'),
            ...$isi,
        ]);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function redirectSaved(string $bagian, array $params = []): RedirectResponse
    {
        return redirect()->route($this->ruteBagian($bagian), $params)
            ->with('dashboard_pesan', 'Data berhasil disimpan.');
    }

    protected function ruteBagian(string $bagian): string
    {
        return $bagian === 'ringkasan' ? 'dashboard' : 'staff.'.$bagian;
    }

    protected function orders(): Builder
    {
        $items = DB::table('order_items')->groupBy('order_id')
            ->selectRaw('order_id,
                CASE WHEN COUNT(estimasi_selesai) = COUNT(*) THEN MAX(estimasi_selesai) END AS estimasi,
                CASE WHEN COUNT(tanggal_selesai) = COUNT(*) THEN MAX(tanggal_selesai) END AS siap');

        return DB::table('orders as o')
            ->join('customers as c', 'c.id', '=', 'o.customer_id')
            ->leftJoinSub($items, 'i', 'i.order_id', '=', 'o.id')
            ->leftJoin('vouchers as v', 'v.order_id', '=', 'o.id')
            ->leftJoin('vouchers as potongan', 'potongan.dipakai_di_order_id', '=', 'o.id')
            ->select(
                'o.*',
                'c.nama as nama_pelanggan',
                'i.estimasi',
                'i.siap',
                'v.id as voucher_id',
                'v.nilai as nilai_voucher',
                'v.dipakai_pada as voucher_dipakai',
                'v.berlaku_sampai as voucher_berlaku',
                'potongan.nilai as potongan_voucher',
            );
    }

    protected function pesananLayakVoucher(): Builder
    {
        $selisihDetik = DB::getDriverName() === 'sqlite'
            ? "strftime('%s', i.siap) - strftime('%s', i.estimasi)"
            : 'TIMESTAMPDIFF(SECOND, i.estimasi, i.siap)';

        return $this->orders()
            ->where('o.status', Order::STATUS_SELESAI)
            ->whereRaw("($selisihDetik) >= ?", [self::BATAS_VOUCHER_MENIT * 60]);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function daftarPesanan(LengthAwarePaginator $orders, array $context = []): array
    {
        return $this->tabel(
            ['Nomor pesanan', 'Pelanggan', 'Sumber', 'Status', 'Estimasi (WITA)', 'Terlambat'],
            $orders,
            fn ($o) => [
                'nilai' => [
                    $o->nomor_pesanan,
                    $o->nama_pemesan ?: $o->nama_pelanggan,
                    ucfirst($o->sumber),
                    ucfirst($o->status),
                    $this->waktu($o->estimasi),
                    $this->durasi($o),
                ],
                'url' => route('staff.pesanan', ['id' => $o->id, ...$context]),
            ],
        );
    }

    /**
     * @param  array<int, string>  $kolom
     * @return array<string, mixed>
     */
    protected function tabel(array $kolom, LengthAwarePaginator $p, callable $map): array
    {
        $p->withQueryString()->through($map);

        return [
            'kolom' => $kolom,
            'baris' => $p->items(),
            'prev' => $p->previousPageUrl(),
            'next' => $p->nextPageUrl(),
        ];
    }

    /**
     * @param  array<int, mixed>  $nilai
     * @return array{nilai: array<int, mixed>, url: ?string}
     */
    protected function row(array $nilai, ?string $bagian = null, ?int $id = null, ?string $tab = null): array
    {
        return [
            'nilai' => $nilai,
            'url' => $bagian ? route($this->ruteBagian($bagian), array_filter(compact('id', 'tab'))) : null,
        ];
    }

    /**
     * @param  array<int|string, string>  $options
     * @return array{name: string, label: string, value: mixed, type: string, options: array<int|string, string>}
     */
    protected function field(
        string $name,
        string $label,
        mixed $value = null,
        string $type = 'text',
        array $options = [],
    ): array {
        return compact('name', 'label', 'value', 'type', 'options');
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @return array{judul: string, url: string, fields: array<int, array<string, mixed>>}
     */
    protected function form(string $judul, string $url, array $fields): array
    {
        return ['judul' => $judul, 'url' => $url, 'fields' => $fields];
    }

    /**
     * @return array<int|string, string>
     */
    protected function pilihanPekerja(string $jabatan): array
    {
        return ['' => 'Belum ditugaskan'] + DB::table('staff_members')
            ->where('jabatan', $jabatan)
            ->orderBy('nama')
            ->pluck('nama', 'id')
            ->all();
    }

    protected function statusVoucher(mixed $dipakai, string $berlaku): string
    {
        return $dipakai ? 'Terpakai' : ($this->lokal($berlaku)->lessThanOrEqualTo(now()) ? 'Kedaluwarsa' : 'Terbit');
    }

    protected function durasi(object $o): string
    {
        if (! $o->estimasi || $o->status === 'dibatalkan' || ($o->status === 'selesai' && ! $o->siap)) {
            return '—';
        }

        $batas = $this->lokal($o->estimasi);
        $akhir = $o->siap ? $this->lokal($o->siap) : now();
        $detik = max(0, $akhir->getTimestamp() - $batas->getTimestamp());

        if ($detik === 0) {
            return '0 menit';
        }

        $menit = (int) floor($detik / 60);

        return ($menit === 0 ? '< 1' : $menit).' menit';
    }

    protected function lokal(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, config('app.timezone'))->setTimezone(self::TZ);
    }

    protected function waktu(?string $value): string
    {
        return $value ? $this->lokal($value)->format('d/m/Y H:i') : '—';
    }

    protected function waktuSimpan(CarbonImmutable $value): string
    {
        return $value->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    protected function rupiah(mixed $nilai): string
    {
        return 'Rp '.number_format((float) $nilai, 2, ',', '.');
    }

    protected function pastikan(bool $ok, string $field, string $pesan): void
    {
        if (! $ok) {
            throw ValidationException::withMessages([$field => $pesan]);
        }
    }
}
