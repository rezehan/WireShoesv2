<?php

namespace App\Http\Controllers\Staff;

use App\Http\Requests\Staff\StoreTokoOrderRequest;
use App\Http\Requests\Staff\UpdateOrderRequest;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\User;
use App\Services\Staff\OrderManagementService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Response;

class OrderController extends StaffController
{
    public function __construct(private readonly OrderManagementService $orderManagement) {}

    public function index(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->authorizeView($request, 'pesanan')) {
            return $redirect;
        }

        $data = $request->validate([
            'tab' => ['sometimes', 'string', 'max:30'],
            'id' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:30'],
            'sumber' => ['nullable', Rule::in([Order::SUMBER_ONLINE, Order::SUMBER_TOKO])],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'filter_cepat' => ['nullable', Rule::in(['semua', 'mendekati_deadline', 'lewat_deadline', 'belum_tiba_cabang'])],
            'urut' => ['nullable', Rule::in(['deadline_terdekat', 'terbaru', 'terlama'])],
            'mulai' => ['nullable', 'date_format:Y-m-d'],
            'akhir' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mulai'],
        ]);

        if (isset($data['id'])) {
            return $this->renderStaff(
                $request,
                'pesanan',
                $this->detailPesanan((int) $data['id'], $request->user(), $data),
                'PesananStaf',
            );
        }

        $tabs = [
            'aktif' => 'Pesanan Aktif',
            'hari_ini' => 'Hari Ini',
            'riwayat' => 'Riwayat Pesanan',
        ];
        $tab = isset($tabs[$data['tab'] ?? '']) ? $data['tab'] : 'aktif';
        $hariIni = CarbonImmutable::today(self::TZ);
        $q = $data['q'] ?? '';
        $sumber = $data['sumber'] ?? '';
        $branchId = isset($data['branch_id']) ? (string) $data['branch_id'] : '';
        $filterCepat = $data['filter_cepat'] ?? 'semua';
        $urut = $data['urut'] ?? ($tab === 'aktif' ? 'deadline_terdekat' : 'terbaru');

        if ($q !== '' && ! isset($data['mulai']) && ! isset($data['akhir']) && ! isset($data['tab'])) {
            $ditemukan = Order::where('nomor_pesanan', $q)->first(['tanggal_masuk', 'status']);

            if ($ditemukan) {
                $tgl = $this->lokal($ditemukan->tanggal_masuk)->toDateString();

                if ($tgl < $hariIni->toDateString() && in_array($ditemukan->status, [Order::STATUS_SELESAI, Order::STATUS_DIBATALKAN], true)) {
                    $tab = 'riwayat';
                    $data['mulai'] = $tgl;
                    $data['akhir'] = $tgl;
                } elseif (in_array($ditemukan->status, [Order::STATUS_SELESAI, Order::STATUS_DIBATALKAN], true)) {
                    $tab = 'hari_ini';
                }
            }
        }

        $sekarangWita = CarbonImmutable::now(self::TZ);
        $sekarangSql = $this->waktuSimpan($sekarangWita);
        $batasEnamJamSql = $this->waktuSimpan($sekarangWita->addHours(self::BATAS_MENDEKATI_DEADLINE_JAM));
        $activeStatuses = [Order::STATUS_DIPESAN, Order::STATUS_DIPROSES, Order::STATUS_DIANTAR];

        $orders = $this->orders()
            ->when($q !== '', fn (Builder $rows) => $rows->where('o.nomor_pesanan', $q))
            ->when($sumber !== '', fn (Builder $rows) => $rows->where('o.sumber', $sumber))
            ->when($branchId !== '', fn (Builder $rows) => $rows->where('o.branch_id', (int) $branchId));

        if ($filterCepat === 'mendekati_deadline') {
            $orders->whereIn('o.status', $activeStatuses)
                ->whereNotNull('i.estimasi')
                ->where('i.estimasi', '>=', $sekarangSql)
                ->where('i.estimasi', '<=', $batasEnamJamSql);
        } elseif ($filterCepat === 'lewat_deadline') {
            $orders->whereIn('o.status', $activeStatuses)
                ->whereNotNull('i.estimasi')
                ->where('i.estimasi', '<', $sekarangSql);
        } elseif ($filterCepat === 'belum_tiba_cabang') {
            $orders->whereIn('o.status', $activeStatuses)
                ->where('o.posisi_barang', '!=', Order::POSISI_DI_CABANG_SIAP);
        }

        $context = [
            'tab' => $tab,
            'q' => $q,
            'sumber' => $sumber,
            'branch_id' => $branchId,
            'filter_cepat' => $filterCepat !== 'semua' ? $filterCepat : '',
            'urut' => $urut,
        ];

        $branchOptions = ['' => 'Semua cabang'] + Branch::aktif()
            ->orderByDesc('is_pusat')
            ->orderBy('nama')
            ->pluck('nama', 'id')
            ->all();

        $filters = [
            $this->field('q', 'Nomor pesanan', $q),
            $this->field('sumber', 'Sumber', $sumber, 'select', [
                '' => 'Semua',
                'online' => 'Online',
                'toko' => 'Toko',
            ]),
            $this->field('branch_id', 'Cabang', $branchId, 'select', $branchOptions),
            $this->field('urut', 'Urutkan', $urut, 'select', [
                'deadline_terdekat' => 'Deadline Terdekat',
                'terbaru' => 'Terbaru',
                'terlama' => 'Terlama',
            ]),
        ];

        if ($tab === 'riwayat') {
            $kemarin = $hariIni->subDay()->toDateString();
            $akhir = $data['akhir'] ?? $kemarin;
            $mulai = $data['mulai'] ?? CarbonImmutable::parse($akhir, self::TZ)->subDays(29)->toDateString();

            $this->pastikan(
                $mulai <= $akhir && $akhir <= $kemarin,
                'akhir',
                'Untuk riwayat, pilih tanggal sampai yang sama atau sesudah tanggal mulai dan paling lambat kemarin.',
            );

            $orders->where(
                'o.tanggal_masuk',
                '>=',
                $this->waktuSimpan(CarbonImmutable::parse($mulai, self::TZ)),
            )->where(
                'o.tanggal_masuk',
                '<',
                $this->waktuSimpan(CarbonImmutable::parse($akhir, self::TZ)->addDay()),
            );

            $filters[] = $this->field('mulai', 'Mulai (WITA)', $mulai, 'date');
            $filters[] = $this->field('akhir', 'Sampai (WITA)', $akhir, 'date');
            $context += compact('mulai', 'akhir');
        } elseif ($tab === 'hari_ini') {
            $orders->where('o.tanggal_masuk', '>=', $this->waktuSimpan($hariIni))
                ->where('o.tanggal_masuk', '<', $this->waktuSimpan($hariIni->addDay()));
        } else {
            $orders->whereIn('o.status', $activeStatuses);
        }

        if ($urut === 'deadline_terdekat') {
            $orders->orderByRaw('CASE WHEN i.estimasi IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('i.estimasi')
                ->orderBy('o.tanggal_masuk')
                ->orderBy('o.id');
        } elseif ($urut === 'terlama') {
            $orders->orderBy('o.tanggal_masuk')
                ->orderBy('o.id');
        } else {
            $orders->orderByDesc('o.tanggal_masuk')
                ->orderByDesc('o.id');
        }

        $baseActive = $this->orders()->whereIn('o.status', $activeStatuses);
        $quickFilters = [
            [
                'key' => 'semua',
                'label' => 'Semua',
                'count' => (clone $baseActive)->count(),
            ],
            [
                'key' => 'mendekati_deadline',
                'label' => 'Mendekati Deadline',
                'count' => (clone $baseActive)
                    ->whereNotNull('i.estimasi')
                    ->where('i.estimasi', '>=', $sekarangSql)
                    ->where('i.estimasi', '<=', $batasEnamJamSql)
                    ->count(),
            ],
            [
                'key' => 'lewat_deadline',
                'label' => 'Lewat Deadline',
                'count' => (clone $baseActive)
                    ->whereNotNull('i.estimasi')
                    ->where('i.estimasi', '<', $sekarangSql)
                    ->count(),
            ],
            [
                'key' => 'belum_tiba_cabang',
                'label' => 'Belum Tiba di Cabang',
                'count' => (clone $baseActive)
                    ->where('o.posisi_barang', '!=', Order::POSISI_DI_CABANG_SIAP)
                    ->count(),
            ],
        ];

        $storeOrderOptions = $tab !== 'riwayat'
            ? [
                'url' => route('staff.pesanan-toko.store'),
                'services' => Service::aktif()->orderBy('nama')->get(['id', 'nama', 'harga', 'estimasi_hari'])
                    ->map(fn (Service $service) => [
                        'id' => $service->id,
                        'nama' => $service->nama,
                        'harga' => $service->hargaMinimum(),
                        'estimasi_hari' => $service->estimasi_hari,
                    ])->values(),
                'branches' => Branch::aktif()->orderByDesc('is_pusat')->orderBy('nama')
                    ->get(['id', 'kode', 'nama', 'is_pusat']),
                'default_branch_id' => $request->user()->branch_id,
            ]
            : null;

        return $this->renderStaff($request, 'pesanan', [
            'tabs' => $tabs,
            'tab' => $tab,
            'filters' => $filters,
            'filterCepat' => $filterCepat,
            'urut' => $urut,
            'quickFilters' => $quickFilters,
            'storeOrderOptions' => $storeOrderOptions,
            'forms' => [],
            ...$this->daftarPesanan(
                $orders->paginate(15),
                array_filter($context, fn ($value) => $value !== ''),
            ),
        ], 'PesananStaf');
    }

    public function storeToko(StoreTokoOrderRequest $request): RedirectResponse
    {
        $order = $this->orderManagement->createStoreOrder($request->validated(), $request->user());

        return $this->redirectSaved('pesanan', ['id' => $order->id, 'tab' => 'hari_ini']);
    }

    public function update(UpdateOrderRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $this->orderManagement->updateOrder($data, $request, $request->user());

        return $this->redirectSaved('pesanan', ['id' => $data['id']]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function detailPesanan(int $id, User $user, array $data): array
    {
        $o = $this->orders()->where('o.id', $id)->first();
        abort_unless($o, 404);

        $pesanan = Order::with([
            'branch',
            'shoes',
            'items.service',
            'items.shoe',
            'items.teknisi',
            'items.statusLogs.status',
            'items.statusLogs.pencatat',
            'locationLogs.pelaku',
            'locationLogs.kurir',
            'payments.pencatat',
        ])->findOrFail($id);

        $metode = $pesanan->metodeSerahTerima();
        $baru = $pesanan->status === Order::STATUS_DIPESAN;
        $forms = [];

        if ($o->status !== 'dibatalkan' && ! $o->diantar_pada && ! $o->diambil_pada) {
            $saranEstimasi = CarbonImmutable::now(self::TZ)
                ->addDays((int) ($pesanan->items->max('service.estimasi_hari') ?? 1))
                ->format('Y-m-d\TH:i');

            $tampilSerah = ! $baru
                && $o->status !== Order::STATUS_DIANTAR
                && ! ($o->status === Order::STATUS_DIPROSES && $metode === 'antar');

            $opsiSerah = match ($metode) {
                'ambil' => [
                    '' => 'Belum diserahterimakan',
                    'ambil' => 'Sudah diambil',
                ],
                'antar' => [
                    '' => 'Belum diserahterimakan',
                    'antar' => 'Sudah diantar',
                ],
                default => [
                    '' => 'Belum diserahterimakan',
                    'antar' => 'Sudah diantar',
                    'ambil' => 'Sudah diambil',
                ],
            };

            $forms[] = $this->form($baru ? 'Terima pesanan' : 'Perbarui pesanan', route('staff.pesanan.update'), [
                $this->field('id', '', $id, 'hidden'),
                $this->field(
                    'status',
                    'Status',
                    $baru ? 'diproses' : $o->status,
                    'select',
                    $this->orderManagement->availableOrderStatuses($o->status, $metode),
                ),
                ...($baru ? [
                    $this->field('estimasi_selesai', 'Estimasi selesai (WITA)', $saranEstimasi, 'datetime-local'),
                ] : []),
                ...($baru ? $pesanan->items->map(fn ($item) => $this->field(
                    'harga_item_'.$item->id,
                    'Harga final '.($item->shoe?->label_sepatu ?? 'Sepatu 1').' · '.$item->service->nama.' (min. '.$this->rupiah($item->service->hargaMinimum()).')',
                    max((float) $item->harga, $item->service->hargaMinimum()),
                    'number',
                ))->all() : []),
                ...(! in_array($o->status, [Order::STATUS_DIANTAR, Order::STATUS_SELESAI], true) ? [
                    $this->field('teknisi_id', 'Teknisi', $o->teknisi_id, 'select', $this->pilihanPekerja('teknisi')),
                ] : []),
                ...($metode !== 'ambil' ? [
                    $this->field('kurir_id', 'Kurir', $o->kurir_id, 'select', $this->pilihanPekerja('kurir')),
                    $this->field(
                        'estimasi_antar',
                        'Estimasi antar (WITA)',
                        $o->estimasi_antar ? $this->lokal($o->estimasi_antar)->format('Y-m-d\TH:i') : null,
                        'datetime-local',
                    ),
                ] : []),
                ...($tampilSerah ? [
                    $this->field('serah', 'Serah terima aktual', '', 'select', $opsiSerah),
                ] : []),
            ]);
        }

        $voucher = $o->voucher_id
            ? $this->rupiah($o->nilai_voucher).' · '.$this->statusVoucher($o->voucher_dipakai, $o->voucher_berlaku)
            : '—';

        $tanggal = $this->lokal($o->tanggal_masuk)->toDateString();
        $hariIni = CarbonImmutable::today(self::TZ)->toDateString();
        $kembali = array_intersect_key($data, array_flip(['tab', 'q', 'sumber', 'branch_id', 'filter_cepat', 'urut']));

        if ($tanggal < $hariIni && ($kembali['tab'] ?? '') === 'riwayat') {
            $kembali += [
                'mulai' => $data['mulai'] ?? $tanggal,
                'akhir' => $data['akhir'] ?? $tanggal,
            ];
        }

        $deadlineKey = $this->statusDeadlineKey($o);
        $deadlineLabel = $this->labelStatusDeadline($deadlineKey);
        $posisiBarang = $pesanan->posisi_barang ?: Order::POSISI_DI_CABANG_MASUK;
        $belumSelesai = $pesanan->unfinishedItems();
        $canManageOps = $o->status !== Order::STATUS_DIBATALKAN && ! $o->diantar_pada && ! $o->diambil_pada;
        $statusBayar = $pesanan->status_pembayaran ?: Order::BAYAR_BELUM;
        $hasMidtransPending = $pesanan->payments->contains(
            fn ($p) => $p->gateway === 'midtrans' && $p->status === 'pending',
        );

        return [
            'urlKembali' => route('staff.pesanan', $kembali),
            'detail' => [
                'Nomor pesanan' => $o->nomor_pesanan,
                'Cabang' => $pesanan->branch?->nama ?? 'Belum ditetapkan',
                'Posisi barang' => Order::labelPosisi($posisiBarang),
                'Status deadline' => $deadlineLabel,
                'Pelanggan' => $o->nama_pemesan ?: $o->nama_pelanggan,
                'Nomor HP' => $o->no_telepon_pemesan ?: $o->no_telepon_pelanggan,
                'Alamat' => $o->alamat_pemesan ?: $o->alamat_pelanggan,
                'Layanan' => $pesanan->items->pluck('service.nama')->filter()->implode(', '),
                'Catatan' => $o->catatan,
                'Status' => Order::labelStatus($o->status),
                'Diterima (WITA)' => $this->waktu($o->diterima_pada),
                'Estimasi selesai (WITA)' => $this->waktu($o->estimasi),
                'Aktual siap (WITA)' => $this->waktu($o->siap),
                'Durasi terlambat' => $this->durasi($o),
                'Cara serah terima' => match ($metode) {
                    'antar' => 'Diantar kurir',
                    'ambil' => 'Ambil di toko',
                    default => 'Belum ditetapkan',
                },
                'Estimasi antar (WITA)' => $this->waktu($o->estimasi_antar),
                'Aktual diantar (WITA)' => $this->waktu($o->diantar_pada),
                'Aktual diambil (WITA)' => $this->waktu($o->diambil_pada),
                'Voucher kompensasi' => $user->isAdmin() ? $voucher : ($o->voucher_id ? 'Sudah diterbitkan' : '—'),
                ($baru ? 'Estimasi harga' : 'Total setelah potongan voucher') => $this->rupiah(
                    max(0, $pesanan->total_harga - ($o->potongan_voucher ?? 0)),
                ),
                'Status pembayaran' => Order::labelStatusPembayaran($statusBayar),
                'Metode pembayaran' => Order::labelMetodePembayaran($pesanan->metode_pembayaran),
                'Waktu bayar (WITA)' => $this->waktu($pesanan->dibayar_pada),
            ],
            'orderInfo' => [
                'id' => $pesanan->id,
                'nomor_pesanan' => $pesanan->nomor_pesanan,
                'status' => $pesanan->status,
                'posisi_barang' => $posisiBarang,
                'posisi_label' => Order::labelPosisi($posisiBarang),
                'deadline_key' => $deadlineKey,
                'deadline_label' => $deadlineLabel,
                'cabang' => $pesanan->branch?->nama,
                'cabang_is_pusat' => (bool) $pesanan->branch?->is_pusat,
                'semua_selesai' => $pesanan->items->isNotEmpty() && $belumSelesai->isEmpty(),
                'belum_selesai_summary' => $pesanan->unfinishedItemsSummary(),
                'bisa_kelola_operasional' => $canManageOps && $pesanan->status !== Order::STATUS_DIPESAN,
                'bisa_update_treatment' => $canManageOps && $pesanan->status !== Order::STATUS_DIPESAN,
                'bisa_retur' => $canManageOps && in_array($posisiBarang, [
                    Order::POSISI_DI_CABANG_SIAP,
                    Order::POSISI_MENUJU_CABANG,
                ], true),
                'status_pembayaran' => $statusBayar,
                'status_pembayaran_label' => Order::labelStatusPembayaran($statusBayar),
                'metode_pembayaran_label' => Order::labelMetodePembayaran($pesanan->metode_pembayaran),
                'bisa_konfirmasi_tunai' => $pesanan->status !== Order::STATUS_DIBATALKAN
                    && $pesanan->status !== Order::STATUS_DIPESAN
                    && $statusBayar !== Order::BAYAR_LUNAS,
                'bisa_sinkron_midtrans' => $hasMidtransPending && $statusBayar !== Order::BAYAR_LUNAS,
            ],
            'payments' => $pesanan->payments->map(fn ($payment): array => [
                'id' => $payment->id,
                'gateway' => $payment->gateway,
                'gateway_order_id' => $payment->gateway_order_id,
                'gross_amount_format' => $this->rupiah($payment->gross_amount),
                'status' => $payment->status,
                'payment_type_label' => Order::labelMetodePembayaran($payment->payment_type ?: $payment->gateway),
                'paid_at' => $this->waktu($payment->paid_at),
                'dicatat_oleh' => $payment->pencatat?->name ?? 'Sistem',
                'created_at' => $this->waktu($payment->created_at),
            ])->values()->all(),
            'shoes' => $this->groupOrderShoes($pesanan, includeLogs: true),
            'locationLogs' => $pesanan->locationLogs->map(fn ($log): array => [
                'id' => $log->id,
                'posisi_dari' => $log->posisi_dari ? Order::labelPosisi($log->posisi_dari) : null,
                'posisi_ke' => Order::labelPosisi($log->posisi_ke),
                'aksi' => $log->aksi,
                'oleh' => $log->pelaku?->name ?? 'Sistem',
                'kurir' => $log->kurir?->nama,
                'catatan' => $log->catatan,
                'waktu' => $this->waktu($log->created_at?->format('Y-m-d H:i:s')),
            ])->values()->all(),
            'teknisiOptions' => $this->pilihanPekerja('teknisi'),
            'kurirOptions' => $this->pilihanPekerja('kurir'),
            'statusPengerjaanOptions' => [
                OrderItem::STATUS_ANTRE => OrderItem::labelStatusPengerjaan(OrderItem::STATUS_ANTRE),
                OrderItem::STATUS_DIKERJAKAN => OrderItem::labelStatusPengerjaan(OrderItem::STATUS_DIKERJAKAN),
                OrderItem::STATUS_SELESAI => OrderItem::labelStatusPengerjaan(OrderItem::STATUS_SELESAI),
                OrderItem::STATUS_RETUR => OrderItem::labelStatusPengerjaan(OrderItem::STATUS_RETUR),
            ],
            'urls' => [
                'itemStatus' => route('staff.pesanan.item.update'),
                'posisi' => route('staff.pesanan.posisi'),
                'retur' => route('staff.pesanan.retur'),
                'bayarTunai' => route('staff.pesanan.pembayaran.tunai'),
                'sinkronMidtrans' => route('staff.pesanan.pembayaran.sinkron'),
            ],
            'forms' => $forms,
        ];
    }
}
