<?php

namespace App\Http\Controllers\Staff;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Response;

class OrderController extends StaffController
{
    private const TRANSISI = [
        Order::STATUS_DIPESAN => [Order::STATUS_DIPESAN, Order::STATUS_DIPROSES, Order::STATUS_DIBATALKAN],
        Order::STATUS_DIPROSES => [Order::STATUS_DIPROSES, Order::STATUS_DIANTAR, Order::STATUS_SELESAI, Order::STATUS_DIBATALKAN],
        Order::STATUS_DIANTAR => [Order::STATUS_DIANTAR, Order::STATUS_SELESAI],
        Order::STATUS_SELESAI => [Order::STATUS_SELESAI],
        Order::STATUS_DIBATALKAN => [Order::STATUS_DIBATALKAN],
    ];

    private const POSISI_TRANSISI = [
        Order::POSISI_DI_CABANG_MASUK => [Order::POSISI_MENUJU_PUSAT, Order::POSISI_DI_PUSAT],
        Order::POSISI_MENUJU_PUSAT => [Order::POSISI_DI_PUSAT],
        Order::POSISI_DI_PUSAT => [Order::POSISI_MENUJU_CABANG, Order::POSISI_DI_CABANG_SIAP],
        Order::POSISI_MENUJU_CABANG => [Order::POSISI_DI_CABANG_SIAP],
        Order::POSISI_DI_CABANG_SIAP => [],
    ];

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

    public function storeToko(Request $request): RedirectResponse
    {
        $this->authorizeWrite($request, adminOnly: false);

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'no_telepon' => ['required', 'string', 'max:20', 'regex:/^[+0-9][0-9 ()-]*$/'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('aktif', true)],
            'service_id' => ['required_without:sepatu', 'nullable', 'integer', 'min:1'],
            'sepatu' => ['required_without:service_id', 'nullable', 'array', 'min:1', 'max:20'],
            'sepatu.*.label_sepatu' => ['required', 'string', 'max:100'],
            'sepatu.*.warna' => ['nullable', 'string', 'max:50'],
            'sepatu.*.catatan' => ['nullable', 'string', 'max:500'],
            'sepatu.*.service_ids' => ['required', 'array', 'min:1'],
            'sepatu.*.service_ids.*' => ['required', 'integer', 'min:1'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $order = DB::transaction(function () use ($data, $request): Order {
            $shoeGroups = $this->resolveStoreShoeGroups($data);
            $user = $request->user();
            $branchId = $data['branch_id'] ?? $user->branch_id;
            $branch = $branchId
                ? Branch::aktif()->find($branchId)
                : Branch::aktif()->cabang()->orderBy('id')->first();

            $posisiAwal = $branch?->is_pusat
                ? Order::POSISI_DI_PUSAT
                : Order::POSISI_DI_CABANG_MASUK;

            $customer = Customer::query()->lockForUpdate()->firstOrCreate([
                'user_id' => null,
                'nama' => $data['nama'],
                'no_telepon' => $data['no_telepon'],
            ], [
                'kode_unik' => 'CST'.Str::upper(Str::random(9)),
                'alamat' => $data['alamat'] ?? null,
            ]);

            $order = Order::buatDenganNomorUnik($customer, [
                'branch_id' => $branch?->id,
                'posisi_barang' => $posisiAwal,
                'sumber' => Order::SUMBER_TOKO,
                'status' => Order::STATUS_DIPESAN,
                'metode_serah_terima' => 'ambil',
                'tanggal_masuk' => now(),
                'nama_pemesan' => $data['nama'],
                'no_telepon_pemesan' => $data['no_telepon'],
                'alamat_pemesan' => $data['alamat'] ?? null,
                'catatan' => $data['catatan'] ?? null,
                'dibuat_oleh' => $user->id,
            ]);

            $status = WorkStatus::firstOrCreate(['nama' => 'Dipesan'], ['urutan' => 1]);

            foreach ($shoeGroups as $index => $group) {
                $shoe = $order->shoes()->create([
                    'urutan' => $index + 1,
                    'label_sepatu' => $group['label_sepatu'],
                    'warna' => $group['warna'],
                    'catatan' => $group['catatan'],
                ]);

                foreach ($group['services'] as $service) {
                    $item = $order->items()->create([
                        'order_shoe_id' => $shoe->id,
                        'service_id' => $service->id,
                        'warna' => $group['warna'],
                        'catatan' => $group['catatan'],
                        'harga' => $service->hargaMinimum(),
                        'status_id' => $status->id,
                        'status_pengerjaan' => OrderItem::STATUS_ANTRE,
                    ]);

                    $item->statusLogs()->create([
                        'status_id' => $status->id,
                        'dicatat_oleh' => $user->id,
                    ]);
                }
            }

            $order->locationLogs()->create([
                'posisi_dari' => null,
                'posisi_ke' => $posisiAwal,
                'aksi' => 'pesanan_dibuat',
                'dilakukan_oleh' => $user->id,
                'catatan' => $branch
                    ? 'Pesanan toko diterima di '.$branch->nama.'.'
                    : 'Pesanan toko dibuat.',
            ]);

            return $order;
        }, attempts: 3);

        return $this->redirectSaved('pesanan', ['id' => $order->id, 'tab' => 'hari_ini']);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorizeWrite($request, adminOnly: false);

        $data = $request->validate([
            'id' => 'required|integer',
            'status' => ['required', Rule::in(array_keys(self::TRANSISI))],
            'teknisi_id' => ['nullable', 'integer', Rule::exists('staff_members', 'id')->where('jabatan', 'teknisi')],
            'kurir_id' => ['nullable', 'integer', Rule::exists('staff_members', 'id')->where('jabatan', 'kurir')],
            'estimasi_selesai' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'estimasi_antar' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'serah' => ['nullable', 'in:antar,ambil'],
        ]);

        DB::transaction(function () use ($data, $request): void {
            $o = Order::query()->lockForUpdate()->findOrFail($data['id']);
            $status = $data['status'];
            $serah = $data['serah'] ?? null;
            $metode = $o->metodeSerahTerima() ?? ($o->sumber === Order::SUMBER_TOKO ? 'ambil' : null);
            $sekarang = now();

            $this->pastikan(
                ! $o->diantar_pada && ! $o->diambil_pada && $o->status !== 'dibatalkan'
                    && in_array($status, self::TRANSISI[$o->status], true),
                'status',
                'Perubahan status pesanan ini tidak tersedia.',
            );

            $this->pastikan(
                ! $serah || $status === 'selesai',
                'serah',
                'Selesaikan pesanan sebelum serah terima.',
            );

            $estimasiSelesai = null;

            if ($o->status === 'dipesan' && $status === 'diproses') {
                $estimasiSelesai = isset($data['estimasi_selesai'])
                    ? CarbonImmutable::parse($data['estimasi_selesai'], self::TZ)
                    : null;

                $this->pastikan(
                    $estimasiSelesai && $estimasiSelesai->greaterThan($sekarang),
                    'estimasi_selesai',
                    'Isi estimasi selesai setelah waktu sekarang.',
                );
            }

            $this->pastikan(
                ! $serah || ! $metode || $serah === $metode,
                'serah',
                'Serah terima aktual harus sesuai dengan cara serah terima yang dipilih.',
            );

            $metode ??= $serah;

            $this->pastikan(
                $status !== Order::STATUS_DIANTAR || $metode === 'antar',
                'status',
                'Status sedang diantar hanya untuk pesanan yang diantar kurir.',
            );

            $this->pastikan(
                ! ($o->status === Order::STATUS_DIPROSES && $status === Order::STATUS_SELESAI && $metode === 'antar'),
                'status',
                'Pesanan yang diantar kurir harus berstatus sedang diantar terlebih dahulu sebelum selesai.',
            );

            if (! in_array($o->status, [Order::STATUS_DIANTAR, Order::STATUS_SELESAI], true) && array_key_exists('teknisi_id', $data)) {
                $o->teknisi_id = $data['teknisi_id'];
            }

            $o->metode_serah_terima = $metode;

            if ($metode === 'ambil') {
                $o->kurir_id = null;
                $o->estimasi_antar = null;
            } else {
                if (array_key_exists('kurir_id', $data)) {
                    $o->kurir_id = $data['kurir_id'];
                }

                if (array_key_exists('estimasi_antar', $data)) {
                    $o->estimasi_antar = $data['estimasi_antar'] !== null
                        ? $this->waktuSimpan(CarbonImmutable::parse($data['estimasi_antar'], self::TZ))
                        : null;
                }
            }

            if ($status === Order::STATUS_DIANTAR) {
                $this->pastikan((bool) $o->kurir_id, 'kurir_id', 'Pilih kurir sebelum mengubah status ke sedang diantar.');
                $this->pastikan((bool) $o->estimasi_antar, 'estimasi_antar', 'Isi estimasi antar sebelum mengubah status ke sedang diantar.');
            }

            if ($o->status === Order::STATUS_DIANTAR && $status === Order::STATUS_SELESAI) {
                $this->pastikan((bool) $o->kurir_id, 'kurir_id', 'Pilih kurir sebelum menyelesaikan pengantaran.');
                $this->pastikan((bool) $o->estimasi_antar, 'estimasi_antar', 'Isi estimasi antar sebelum menyelesaikan pengantaran.');
            }

            $this->pastikan(
                $serah !== 'antar' || ($o->kurir_id && $o->estimasi_antar),
                'serah',
                'Pilih kurir dan isi estimasi antar.',
            );

            if ($status !== $o->status) {
                $items = $o->items()->with(['service', 'shoe'])->lockForUpdate()->get();
                $o->setRelation('items', $items);

                $this->pastikan(
                    $status === 'dibatalkan' || $items->isNotEmpty(),
                    'status',
                    'Pesanan ini belum memiliki item.',
                );

                if (in_array($status, [Order::STATUS_DIANTAR, Order::STATUS_SELESAI], true)) {
                    $this->pastikanSemuaTreatmentSelesai($o, 'status');
                }

                if ($estimasiSelesai && ! $o->diterima_pada) {
                    $o->diterima_pada = $sekarang;
                    $o->diterima_oleh = $request->user()->id;
                }

                $hargaFinal = [];

                if ($estimasiSelesai) {
                    $aturan = [];
                    $pesan = [];

                    foreach ($items as $item) {
                        $field = 'harga_item_'.$item->id;
                        $minimum = $item->service->hargaMinimum();

                        $aturan[$field] = [
                            'required',
                            'numeric',
                            'decimal:0,2',
                            'min:'.number_format($minimum, 2, '.', ''),
                            'max:9999999999.99',
                        ];

                        $pesan[$field.'.required'] = 'Isi harga final.';
                        $pesan[$field.'.min'] = 'Harga final minimal '.$this->rupiah($minimum).'.';
                    }

                    $hargaFinal = $request->validate($aturan, $pesan);
                }

                $statusDibatalkan = $status === Order::STATUS_DIBATALKAN
                    ? WorkStatus::firstOrCreate(['nama' => 'Dibatalkan'], ['urutan' => 5])
                    : null;

                foreach ($items as $item) {
                    if ($estimasiSelesai) {
                        $item->estimasi_selesai = $this->waktuSimpan($estimasiSelesai);
                        $item->harga = $hargaFinal['harga_item_'.$item->id];

                        if (! $item->teknisi_id && $o->teknisi_id) {
                            $item->teknisi_id = $o->teknisi_id;
                        }
                    }

                    if ($statusDibatalkan) {
                        $item->status_id = $statusDibatalkan->id;
                        $item->save();

                        $item->statusLogs()->create([
                            'status_id' => $statusDibatalkan->id,
                            'dicatat_oleh' => $request->user()->id,
                            'catatan' => 'Pesanan dibatalkan.',
                        ]);

                        continue;
                    }

                    if (in_array($status, [Order::STATUS_DIANTAR, Order::STATUS_SELESAI], true) && ! $item->tanggal_selesai) {
                        $item->tanggal_selesai = $sekarang;
                    }

                    $item->save();
                }
            }

            if ($serah === 'antar' || ($o->status === Order::STATUS_DIANTAR && $status === Order::STATUS_SELESAI)) {
                $o->diantar_pada = $sekarang;
            }

            if ($serah === 'ambil') {
                $o->diambil_pada = $sekarang;
                $o->diambil_oleh = $request->user()->id;
            }

            $posisiSebelumnya = null;

            if (($status === Order::STATUS_SELESAI || $serah !== null) && $o->posisi_barang !== Order::POSISI_DI_CABANG_SIAP) {
                $posisiSebelumnya = $o->posisi_barang ?: Order::POSISI_DI_CABANG_MASUK;
                $o->posisi_barang = Order::POSISI_DI_CABANG_SIAP;
            }

            $o->status = $status;
            $o->save();

            if ($posisiSebelumnya !== null) {
                $o->locationLogs()->create([
                    'posisi_dari' => $posisiSebelumnya,
                    'posisi_ke' => Order::POSISI_DI_CABANG_SIAP,
                    'aksi' => 'pesanan_selesai',
                    'dilakukan_oleh' => $request->user()->id,
                    'catatan' => 'Otomatis diperbarui saat pesanan selesai.',
                ]);
            }
        }, attempts: 3);

        return $this->redirectSaved('pesanan', ['id' => $data['id']]);
    }

    public function updateItemStatus(Request $request): RedirectResponse
    {
        $this->authorizeWrite($request, adminOnly: false, allowedRoles: [
            User::ROLE_ADMIN,
            User::ROLE_KASIR,
            User::ROLE_TEKNISI,
        ]);

        $data = $request->validate([
            'order_item_id' => ['required', 'integer', 'exists:order_items,id'],
            'status_pengerjaan' => ['required', Rule::in(OrderItem::STATUS_PENGERJAAN_LIST)],
            'teknisi_id' => ['nullable', 'integer', Rule::exists('staff_members', 'id')->where('jabatan', 'teknisi')],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($data, $request): void {
            $user = $request->user();
            $item = OrderItem::query()->lockForUpdate()->findOrFail($data['order_item_id']);
            $order = Order::query()->lockForUpdate()->findOrFail($item->order_id);

            $this->pastikan(
                $order->status !== Order::STATUS_DIBATALKAN
                    && ! $order->diantar_pada
                    && ! $order->diambil_pada,
                'status_pengerjaan',
                'Pesanan yang sudah selesai diserahkan atau dibatalkan tidak dapat diubah.',
            );

            $this->pastikan(
                $order->status !== Order::STATUS_DIPESAN,
                'status_pengerjaan',
                'Terima pesanan terlebih dahulu sebelum memperbarui progres treatment.',
            );

            if ($user->isTeknisi()) {
                $this->pastikan(
                    $order->posisi_barang === Order::POSISI_DI_PUSAT,
                    'status_pengerjaan',
                    'Teknisi hanya dapat memperbarui treatment untuk sepatu yang berada di Pusat Pettarani.',
                );
            }

            $statusBaru = $data['status_pengerjaan'];
            $workStatus = OrderItem::workStatusFor($statusBaru);

            $item->status_pengerjaan = $statusBaru;
            $item->status_id = $workStatus->id;
            $item->tanggal_selesai = $statusBaru === OrderItem::STATUS_SELESAI ? now() : null;

            if ($user->isTeknisi()) {
                $staffId = $user->staffMember?->id;
                $item->teknisi_id = $data['teknisi_id'] ?? $staffId ?? $item->teknisi_id;
            } elseif (array_key_exists('teknisi_id', $data)) {
                $item->teknisi_id = $data['teknisi_id'];
            }

            $item->save();

            if (! $order->teknisi_id && $item->teknisi_id) {
                $order->teknisi_id = $item->teknisi_id;
                $order->save();
            }

            $item->statusLogs()->create([
                'status_id' => $workStatus->id,
                'dicatat_oleh' => $user->id,
                'catatan' => $data['catatan'] ?? null,
            ]);
        }, attempts: 3);

        return back()->with('dashboard_pesan', 'Status treatment berhasil diperbarui.');
    }

    public function updatePosition(Request $request): RedirectResponse
    {
        $this->authorizeWrite($request, adminOnly: false, allowedRoles: [
            User::ROLE_ADMIN,
            User::ROLE_KASIR,
            User::ROLE_TEKNISI,
            User::ROLE_KURIR,
        ]);

        $data = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'posisi_barang' => ['required', Rule::in(Order::POSISI_LIST)],
            'aksi' => ['nullable', 'string', 'max:50'],
            'kurir_id' => ['nullable', 'integer', Rule::exists('staff_members', 'id')->where('jabatan', 'kurir')],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($data, $request): void {
            $user = $request->user();
            $order = Order::query()->with('branch:id,is_pusat')->lockForUpdate()->findOrFail($data['order_id']);
            $posisiDari = $order->posisi_barang ?: Order::POSISI_DI_CABANG_MASUK;
            $posisiKe = $data['posisi_barang'];

            $this->pastikan(
                $order->status !== Order::STATUS_DIBATALKAN
                    && ! $order->diantar_pada
                    && ! $order->diambil_pada,
                'posisi_barang',
                'Posisi barang tidak dapat diubah untuk pesanan yang sudah selesai diserahkan atau dibatalkan.',
            );

            $this->pastikan(
                $order->status !== Order::STATUS_DIPESAN,
                'posisi_barang',
                'Terima pesanan terlebih dahulu sebelum memindahkan posisi barang.',
            );

            $allowedNext = self::POSISI_TRANSISI[$posisiDari] ?? [];

            $this->pastikan(
                in_array($posisiKe, $allowedNext, true),
                'posisi_barang',
                'Perpindahan posisi dari "'.Order::labelPosisi($posisiDari).'" ke "'.Order::labelPosisi($posisiKe).'" tidak valid.',
            );

            if ($user->isTeknisi()) {
                $allowedTeknisiTargets = [Order::POSISI_DI_PUSAT, Order::POSISI_MENUJU_CABANG];

                if ($order->branch?->is_pusat) {
                    $allowedTeknisiTargets[] = Order::POSISI_DI_CABANG_SIAP;
                }

                $this->pastikan(
                    in_array($posisiKe, $allowedTeknisiTargets, true),
                    'posisi_barang',
                    'Teknisi hanya dapat mengonfirmasi barang tiba di pusat, kirim ke cabang, atau siap diambil untuk pesanan cabang pusat.',
                );
            }

            if ($user->isKurir()) {
                $this->pastikan(
                    in_array($posisiKe, [
                        Order::POSISI_MENUJU_PUSAT,
                        Order::POSISI_DI_PUSAT,
                        Order::POSISI_MENUJU_CABANG,
                        Order::POSISI_DI_CABANG_SIAP,
                    ], true),
                    'posisi_barang',
                    'Kurir hanya dapat mengonfirmasi penjemputan dan pengantaran antar cabang dan pusat.',
                );
            }

            if (in_array($posisiKe, [Order::POSISI_MENUJU_CABANG, Order::POSISI_DI_CABANG_SIAP], true)) {
                $this->pastikanSemuaTreatmentSelesai($order, 'posisi_barang');
            }

            $kurirId = $data['kurir_id'] ?? ($user->isKurir() ? $user->staffMember?->id : null);

            $order->posisi_barang = $posisiKe;
            $order->save();

            $order->locationLogs()->create([
                'posisi_dari' => $posisiDari,
                'posisi_ke' => $posisiKe,
                'aksi' => $data['aksi'] ?? 'update_posisi',
                'dilakukan_oleh' => $user->id,
                'kurir_id' => $kurirId,
                'catatan' => $data['catatan'] ?? null,
            ]);
        }, attempts: 3);

        return back()->with('dashboard_pesan', 'Posisi barang berhasil diperbarui.');
    }

    public function returnToCenter(Request $request): RedirectResponse
    {
        $this->authorizeWrite($request, adminOnly: false, allowedRoles: [
            User::ROLE_ADMIN,
            User::ROLE_KASIR,
        ]);

        $data = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['required', 'integer', 'distinct'],
            'alasan' => ['required', 'string', 'min:3', 'max:255'],
            'posisi_tujuan' => ['nullable', Rule::in([Order::POSISI_DI_CABANG_MASUK, Order::POSISI_MENUJU_PUSAT])],
        ], [
            'item_ids.required' => 'Pilih minimal satu treatment yang bermasalah.',
            'item_ids.min' => 'Pilih minimal satu treatment yang bermasalah.',
            'alasan.required' => 'Isi catatan alasan retur ke pusat.',
            'alasan.min' => 'Alasan retur minimal 3 karakter.',
        ]);

        $orderId = DB::transaction(function () use ($data, $request): int {
            $user = $request->user();
            $order = Order::query()->lockForUpdate()->findOrFail($data['order_id']);

            $this->pastikan(
                $order->status !== Order::STATUS_DIBATALKAN
                    && ! $order->diantar_pada
                    && ! $order->diambil_pada,
                'order_id',
                'Pesanan yang sudah diserahterimakan atau dibatalkan tidak dapat diretur.',
            );

            $this->pastikan(
                in_array($order->posisi_barang, [Order::POSISI_DI_CABANG_SIAP, Order::POSISI_MENUJU_CABANG], true),
                'order_id',
                'Retur ke pusat hanya tersedia untuk barang yang sedang menuju cabang atau sudah tiba di cabang.',
            );

            $items = $order->items()->with(['service', 'shoe'])->whereIn('id', $data['item_ids'])->lockForUpdate()->get();

            $this->pastikan(
                $items->count() === count($data['item_ids']),
                'item_ids',
                'Treatment yang dipilih tidak valid untuk pesanan ini.',
            );

            $workStatusRetur = OrderItem::workStatusFor(OrderItem::STATUS_RETUR);
            $namaTreatment = [];

            foreach ($items as $item) {
                $item->status_pengerjaan = OrderItem::STATUS_RETUR;
                $item->status_id = $workStatusRetur->id;
                $item->tanggal_selesai = null;
                $item->save();

                $item->statusLogs()->create([
                    'status_id' => $workStatusRetur->id,
                    'dicatat_oleh' => $user->id,
                    'catatan' => 'Retur ke pusat: '.$data['alasan'],
                ]);

                $namaTreatment[] = ($item->shoe?->label_sepatu ?? 'Sepatu 1').' - '.($item->service?->nama ?? 'Treatment');
            }

            $posisiDari = $order->posisi_barang;
            $posisiKe = $data['posisi_tujuan'] ?? Order::POSISI_DI_CABANG_MASUK;

            $order->posisi_barang = $posisiKe;

            if (in_array($order->status, [Order::STATUS_SELESAI, Order::STATUS_DIANTAR], true)) {
                $order->status = Order::STATUS_DIPROSES;
            }

            $order->save();

            $order->locationLogs()->create([
                'posisi_dari' => $posisiDari,
                'posisi_ke' => $posisiKe,
                'aksi' => 'retur_ke_pusat',
                'dilakukan_oleh' => $user->id,
                'catatan' => 'Retur ke pusat: '.$data['alasan'].' ('.implode(', ', $namaTreatment).')',
            ]);

            return $order->id;
        }, attempts: 3);

        return redirect()->route('staff.pesanan', ['id' => $orderId])
            ->with('dashboard_pesan', 'Pesanan dikembalikan ke pusat untuk pengerjaan ulang.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array{label_sepatu: string, warna: ?string, catatan: ?string, services: array<int, Service>}>
     */
    private function resolveStoreShoeGroups(array $data): array
    {
        if (! empty($data['sepatu'])) {
            $groups = [];

            foreach ($data['sepatu'] as $idx => $entry) {
                $services = [];

                foreach ($entry['service_ids'] as $serviceId) {
                    $service = Service::aktif()->lockForUpdate()->find($serviceId);
                    $this->pastikan($service !== null, 'sepatu.'.$idx.'.service_ids', 'Pilih layanan yang masih aktif.');
                    $services[] = $service;
                }

                $groups[] = [
                    'label_sepatu' => $entry['label_sepatu'],
                    'warna' => $entry['warna'] ?? null,
                    'catatan' => $entry['catatan'] ?? null,
                    'services' => $services,
                ];
            }

            return $groups;
        }

        $service = Service::aktif()->lockForUpdate()->find($data['service_id']);
        $this->pastikan($service !== null, 'service_id', 'Pilih layanan yang masih aktif.');

        return [[
            'label_sepatu' => 'Sepatu 1',
            'warna' => null,
            'catatan' => null,
            'services' => [$service],
        ]];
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
                    $this->pilihanStatus($o->status, $metode),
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
            ],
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
            ],
            'forms' => $forms,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function pilihanStatus(string $statusSaatIni, ?string $metode): array
    {
        $states = match (true) {
            $statusSaatIni === Order::STATUS_DIPROSES && $metode === 'antar' => [
                Order::STATUS_DIPROSES,
                Order::STATUS_DIANTAR,
                Order::STATUS_DIBATALKAN,
            ],
            $statusSaatIni === Order::STATUS_DIPROSES && $metode === 'ambil' => [
                Order::STATUS_DIPROSES,
                Order::STATUS_SELESAI,
                Order::STATUS_DIBATALKAN,
            ],
            default => self::TRANSISI[$statusSaatIni],
        };

        $options = [];

        foreach ($states as $state) {
            $options[$state] = Order::labelStatus($state);
        }

        return $options;
    }
}
