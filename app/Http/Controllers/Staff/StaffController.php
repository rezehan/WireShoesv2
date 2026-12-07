<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderShoe;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

abstract class StaffController extends Controller
{
    protected const TZ = 'Asia/Makassar';

    protected const BATAS_VOUCHER_MENIT = 60;

    protected const BATAS_MENDEKATI_DEADLINE_JAM = 6;

    protected const MENU = [
        'ringkasan' => 'Ringkasan',
        'pesanan' => 'Pesanan',
        'teknisi' => 'Kerja Teknisi',
        'kurir' => 'Tugas Kurir',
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

    /**
     * @param  array<int, string>  $allowedRoles
     */
    protected function authorizeWrite(Request $request, bool $adminOnly = true, array $allowedRoles = []): void
    {
        $user = $request->user();

        abort_unless($user->isStaf() && $user->hasVerifiedEmail(), 403);

        if ($allowedRoles !== []) {
            abort_unless(in_array($user->role, $allowedRoles, true), 403);

            return;
        }

        if ($adminOnly) {
            abort_unless($user->isAdmin(), 403);

            return;
        }

        abort_unless($user->isAdminAtauKasir(), 403);
    }

    /**
     * @return array<string, string>
     */
    protected function menuFor(User $user): array
    {
        return match ($user->role) {
            User::ROLE_ADMIN => self::MENU,
            User::ROLE_KASIR => [
                'ringkasan' => self::MENU['ringkasan'],
                'pesanan' => self::MENU['pesanan'],
            ],
            User::ROLE_TEKNISI => [
                'teknisi' => self::MENU['teknisi'],
            ],
            User::ROLE_KURIR => [
                'kurir' => self::MENU['kurir'],
            ],
            default => [],
        };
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
            ->selectRaw("order_id,
                CASE WHEN COUNT(estimasi_selesai) = COUNT(*) THEN MAX(estimasi_selesai) END AS estimasi,
                CASE WHEN COUNT(tanggal_selesai) = COUNT(*) THEN MAX(tanggal_selesai) END AS siap,
                COUNT(*) AS total_treatment,
                SUM(CASE WHEN status_pengerjaan = 'selesai' THEN 1 ELSE 0 END) AS selesai_treatment,
                SUM(CASE WHEN status_pengerjaan = 'retur' THEN 1 ELSE 0 END) AS retur_treatment");

        return DB::table('orders as o')
            ->join('customers as c', 'c.id', '=', 'o.customer_id')
            ->leftJoin('branches as b', 'b.id', '=', 'o.branch_id')
            ->leftJoinSub($items, 'i', 'i.order_id', '=', 'o.id')
            ->leftJoin('vouchers as v', 'v.order_id', '=', 'o.id')
            ->leftJoin('vouchers as potongan', 'potongan.dipakai_di_order_id', '=', 'o.id')
            ->select(
                'o.*',
                'c.nama as nama_pelanggan',
                'c.no_telepon as no_telepon_pelanggan',
                'c.alamat as alamat_pelanggan',
                'b.nama as nama_cabang',
                'b.is_pusat as cabang_is_pusat',
                'i.estimasi',
                'i.siap',
                'i.total_treatment',
                'i.selesai_treatment',
                'i.retur_treatment',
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
            [
                'Nomor pesanan',
                'Pelanggan',
                'Nomor HP',
                'Sumber',
                'Status',
                'Estimasi (WITA)',
                'Terlambat',
                'Status Deadline',
                'Posisi Barang',
            ],
            $orders,
            fn ($o) => [
                'nilai' => [
                    $o->nomor_pesanan,
                    $o->nama_pemesan ?: $o->nama_pelanggan,
                    $o->no_telepon_pemesan ?: $o->no_telepon_pelanggan,
                    ucfirst($o->sumber),
                    Order::labelStatus($o->status),
                    $this->waktu($o->estimasi),
                    $this->durasi($o),
                    $this->labelStatusDeadline($this->statusDeadlineKey($o)),
                    Order::labelPosisi($o->posisi_barang ?? Order::POSISI_DI_CABANG_MASUK),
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
     * @return array{name: string, label: string, value: mixed, type: string, options: array<int|string, string>, locked?: bool}
     */
    protected function field(
        string $name,
        string $label,
        mixed $value = null,
        string $type = 'text',
        array $options = [],
        bool $locked = false,
    ): array {
        $field = compact('name', 'label', 'value', 'type', 'options');

        if ($locked) {
            $field['locked'] = true;
        }

        return $field;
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

    protected function statusDeadlineKey(object $o): ?string
    {
        $estimasi = $o->estimasi ?? null;

        if (! $estimasi || in_array($o->status, [Order::STATUS_SELESAI, Order::STATUS_DIBATALKAN], true)) {
            return null;
        }

        $batas = $this->lokal((string) $estimasi);
        $sekarang = CarbonImmutable::now(self::TZ);

        if ($batas->lessThan($sekarang)) {
            return 'lewat';
        }

        if ($batas->lessThanOrEqualTo($sekarang->addHours(self::BATAS_MENDEKATI_DEADLINE_JAM))) {
            return 'mendekati';
        }

        return 'aman';
    }

    protected function labelStatusDeadline(?string $key): string
    {
        return match ($key) {
            'aman' => 'Aman',
            'mendekati' => 'Mendekati Deadline',
            'lewat' => 'Lewat Deadline',
            default => '—',
        };
    }

    protected function pastikanSemuaTreatmentSelesai(Order $order, string $field = 'posisi_barang'): void
    {
        $order->loadMissing(['items.service', 'items.shoe']);

        $this->pastikan(
            $order->items->isNotEmpty(),
            $field,
            'Pesanan ini belum memiliki treatment untuk diperiksa.',
        );

        $belum = $order->unfinishedItems();

        if ($belum->isNotEmpty()) {
            throw ValidationException::withMessages([
                $field => 'Tidak dapat melanjutkan karena masih ada treatment yang belum selesai: '.$order->unfinishedItemsSummary().'.',
            ]);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function groupOrderShoes(Order $order, bool $includeLogs = false): array
    {
        $order->loadMissing([
            'shoes',
            'items.service',
            'items.shoe',
            'items.teknisi',
            ...($includeLogs ? ['items.statusLogs.status', 'items.statusLogs.pencatat'] : []),
        ]);

        $shoesById = $order->shoes->keyBy('id');
        $grouped = $order->items->groupBy(fn (OrderItem $item) => $item->order_shoe_id ?: 0);
        $result = [];

        foreach ($order->shoes as $shoe) {
            $items = $grouped->get($shoe->id, collect());

            if ($items->isEmpty()) {
                continue;
            }

            $result[] = $this->formatShoeGroup($shoe, $items, $includeLogs);
        }

        $orphanItems = $grouped->get(0, collect());

        if ($orphanItems->isNotEmpty()) {
            $result[] = $this->formatShoeGroup(null, $orphanItems, $includeLogs);
        }

        return $result;
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @return array<string, mixed>
     */
    private function formatShoeGroup(?OrderShoe $shoe, $items, bool $includeLogs): array
    {
        return [
            'id' => $shoe?->id,
            'label' => $shoe?->label_sepatu ?? 'Sepatu 1',
            'warna' => $shoe?->warna,
            'catatan' => $shoe?->catatan,
            'items' => $items->map(function (OrderItem $item) use ($includeLogs): array {
                $statusKey = $item->status_pengerjaan ?: OrderItem::STATUS_ANTRE;

                $data = [
                    'id' => $item->id,
                    'service_nama' => $item->service?->nama ?? 'Layanan',
                    'harga_format' => $this->rupiah($item->harga),
                    'status_pengerjaan' => $statusKey,
                    'status_label' => OrderItem::labelStatusPengerjaan($statusKey),
                    'teknisi_id' => $item->teknisi_id,
                    'teknisi_nama' => $item->teknisi?->nama ?? 'Belum ditugaskan',
                    'estimasi_selesai' => $this->waktu($item->estimasi_selesai?->format('Y-m-d H:i:s')),
                    'tanggal_selesai' => $this->waktu($item->tanggal_selesai?->format('Y-m-d H:i:s')),
                ];

                if ($includeLogs) {
                    $data['logs'] = $item->statusLogs->map(fn ($log): array => [
                        'id' => $log->id,
                        'status' => $log->status?->nama ?? '—',
                        'oleh' => $log->pencatat?->name ?? 'Sistem',
                        'catatan' => $log->catatan,
                        'waktu' => $this->waktu($log->created_at?->format('Y-m-d H:i:s')),
                    ])->values()->all();
                }

                return $data;
            })->values()->all(),
        ];
    }

    protected function durasi(object $o): string
    {
        if (
            ! $o->estimasi
            || $o->status === Order::STATUS_DIBATALKAN
            || (in_array($o->status, [Order::STATUS_DIANTAR, Order::STATUS_SELESAI], true) && ! $o->siap)
        ) {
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

    protected function lokal(DateTimeInterface|string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, config('app.timezone'))->setTimezone(self::TZ);
    }

    protected function waktu(DateTimeInterface|string|null $value): string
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
