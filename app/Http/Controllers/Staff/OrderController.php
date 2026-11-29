<?php

namespace App\Http\Controllers\Staff;

use App\Models\Customer;
use App\Models\Order;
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
        'dipesan' => ['dipesan', 'diproses', 'dibatalkan'],
        'diproses' => ['diproses', 'selesai', 'dibatalkan'],
        'selesai' => ['selesai'],
        'dibatalkan' => ['dibatalkan'],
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

        $tabs = ['hari_ini' => 'Hari Ini', 'riwayat' => 'Riwayat Pesanan'];
        $tab = ($data['tab'] ?? '') === 'riwayat' ? 'riwayat' : 'hari_ini';
        $hariIni = CarbonImmutable::today(self::TZ);
        $q = $data['q'] ?? '';
        $sumber = $data['sumber'] ?? '';

        if ($q !== '' && ! isset($data['mulai']) && ! isset($data['akhir'])) {
            $ditemukan = Order::where('nomor_pesanan', $q)->first(['tanggal_masuk']);

            if ($ditemukan) {
                $tgl = $this->lokal($ditemukan->tanggal_masuk)->toDateString();

                if ($tgl < $hariIni->toDateString()) {
                    $tab = 'riwayat';
                    $data['mulai'] = $tgl;
                    $data['akhir'] = $tgl;
                } else {
                    $tab = 'hari_ini';
                }
            }
        }

        $orders = $this->orders()
            ->when($q !== '', fn (Builder $rows) => $rows->where('o.nomor_pesanan', $q))
            ->when($sumber !== '', fn (Builder $rows) => $rows->where('o.sumber', $sumber))
            ->orderByDesc('o.tanggal_masuk')
            ->orderByDesc('o.id');

        $context = ['tab' => $tab, 'q' => $q, 'sumber' => $sumber];
        $filters = [
            $this->field('q', 'Nomor pesanan', $q),
            $this->field('sumber', 'Sumber', $sumber, 'select', [
                '' => 'Semua',
                'online' => 'Online',
                'toko' => 'Toko',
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
        } else {
            $orders->where('o.tanggal_masuk', '>=', $this->waktuSimpan($hariIni))
                ->where('o.tanggal_masuk', '<', $this->waktuSimpan($hariIni->addDay()));
        }

        return $this->renderStaff($request, 'pesanan', [
            'tabs' => $tabs,
            'tab' => $tab,
            'filters' => $filters,
            'forms' => $tab === 'hari_ini' ? [$this->formPesananToko()] : [],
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
            'service_id' => ['required', 'integer', 'min:1'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $order = DB::transaction(function () use ($data, $request): Order {
            $service = Service::aktif()->lockForUpdate()->find($data['service_id']);
            $this->pastikan($service !== null, 'service_id', 'Pilih layanan yang masih aktif.');

            $customer = Customer::query()->lockForUpdate()->firstOrCreate([
                'user_id' => null,
                'nama' => $data['nama'],
                'no_telepon' => $data['no_telepon'],
            ], [
                'kode_unik' => 'CST'.Str::upper(Str::random(9)),
                'alamat' => $data['alamat'] ?? null,
            ]);

            $order = Order::buatDenganNomorUnik($customer, [
                'sumber' => Order::SUMBER_TOKO,
                'status' => Order::STATUS_DIPESAN,
                'tanggal_masuk' => now(),
                'nama_pemesan' => $data['nama'],
                'no_telepon_pemesan' => $data['no_telepon'],
                'alamat_pemesan' => $data['alamat'] ?? null,
                'catatan' => $data['catatan'] ?? null,
                'dibuat_oleh' => $request->user()->id,
            ]);

            $status = WorkStatus::firstOrCreate(['nama' => 'Dipesan'], ['urutan' => 1]);

            $item = $order->items()->create([
                'service_id' => $service->id,
                'harga' => $service->hargaMinimum(),
                'status_id' => $status->id,
            ]);

            $item->statusLogs()->create([
                'status_id' => $status->id,
                'dicatat_oleh' => $request->user()->id,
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
            'metode_serah_terima' => ['nullable', 'in:antar,ambil'],
            'serah' => ['nullable', 'in:antar,ambil'],
        ]);

        DB::transaction(function () use ($data, $request): void {
            $o = Order::query()->lockForUpdate()->findOrFail($data['id']);
            $status = $data['status'];
            $serah = $data['serah'] ?? null;
            $metode = $data['metode_serah_terima'] ?? $o->metodeSerahTerima();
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

                $this->pastikan($metode !== null, 'metode_serah_terima', 'Pilih cara serah terima.');
            }

            $this->pastikan(
                ! $serah || ! $metode || $serah === $metode,
                'serah',
                'Serah terima aktual harus sesuai dengan cara serah terima yang dipilih.',
            );

            $metode ??= $serah;

            if ($o->status !== 'selesai' && array_key_exists('teknisi_id', $data)) {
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

            $this->pastikan(
                $serah !== 'antar' || ($o->kurir_id && $o->estimasi_antar),
                'serah',
                'Pilih kurir dan isi estimasi antar.',
            );

            if ($status !== $o->status) {
                $items = $o->items()->with('service')->lockForUpdate()->get();

                $this->pastikan(
                    $status === 'dibatalkan' || $items->isNotEmpty(),
                    'status',
                    'Pesanan ini belum memiliki item.',
                );

                $statusKerja = WorkStatus::firstOrCreate(['nama' => ucfirst($status)], [
                    'urutan' => ['diproses' => 2, 'selesai' => 3, 'dibatalkan' => 4][$status],
                ]);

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

                foreach ($items as $item) {
                    if ($estimasiSelesai) {
                        $item->estimasi_selesai = $this->waktuSimpan($estimasiSelesai);
                        $item->harga = $hargaFinal['harga_item_'.$item->id];
                    }

                    if ($status === 'selesai' && ! $item->tanggal_selesai) {
                        $item->tanggal_selesai = $sekarang;
                    }

                    $item->status_id = $statusKerja->id;
                    $item->save();

                    $item->statusLogs()->create([
                        'status_id' => $statusKerja->id,
                        'dicatat_oleh' => $request->user()->id,
                    ]);
                }
            }

            if ($serah === 'antar') {
                $o->diantar_pada = $sekarang;
            }

            if ($serah === 'ambil') {
                $o->diambil_pada = $sekarang;
                $o->diambil_oleh = $request->user()->id;
            }

            $o->status = $status;
            $o->save();
        }, attempts: 3);

        return $this->redirectSaved('pesanan', ['id' => $data['id']]);
    }

    /**
     * @return array{judul: string, url: string, fields: array<int, array<string, mixed>>}
     */
    private function formPesananToko(): array
    {
        $layanan = Service::aktif()->orderBy('nama')->get()->mapWithKeys(
            fn (Service $service) => [
                $service->id => $service->nama.' · mulai '.$this->rupiah($service->hargaMinimum()),
            ],
        )->all();

        return $this->form('Buat pesanan toko', route('staff.pesanan-toko.store'), [
            $this->field('nama', 'Nama pelanggan', ''),
            $this->field('no_telepon', 'Nomor HP', '', 'tel'),
            $this->field('alamat', 'Alamat (opsional untuk ambil di toko)', ''),
            $this->field('service_id', 'Layanan', '', 'select', ['' => 'Pilih layanan'] + $layanan),
            $this->field('catatan', 'Catatan kondisi sepatu', ''),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function detailPesanan(int $id, User $user, array $data): array
    {
        $o = $this->orders()->where('o.id', $id)->first();
        abort_unless($o, 404);

        $pesanan = Order::with('items.service')->findOrFail($id);
        $metode = $pesanan->metodeSerahTerima();
        $baru = $pesanan->status === Order::STATUS_DIPESAN;
        $forms = [];

        if ($o->status !== 'dibatalkan' && ! $o->diantar_pada && ! $o->diambil_pada) {
            $states = self::TRANSISI[$o->status];

            $saranEstimasi = CarbonImmutable::now(self::TZ)
                ->addDays((int) ($pesanan->items->max('service.estimasi_hari') ?? 1))
                ->format('Y-m-d\TH:i');

            $forms[] = $this->form($baru ? 'Terima pesanan' : 'Perbarui pesanan', route('staff.pesanan.update'), [
                $this->field('id', '', $id, 'hidden'),
                $this->field(
                    'status',
                    'Status',
                    $baru ? 'diproses' : $o->status,
                    'select',
                    array_combine($states, array_map('ucfirst', $states)),
                ),
                ...($baru ? [
                    $this->field('estimasi_selesai', 'Estimasi selesai (WITA)', $saranEstimasi, 'datetime-local'),
                ] : []),
                ...($baru ? $pesanan->items->map(fn ($item) => $this->field(
                    'harga_item_'.$item->id,
                    'Harga final '.$item->service->nama.' (min. '.$this->rupiah($item->service->hargaMinimum()).')',
                    max((float) $item->harga, $item->service->hargaMinimum()),
                    'number',
                ))->all() : []),
                $this->field(
                    'metode_serah_terima',
                    'Cara serah terima',
                    $metode ?? ($baru && $o->sumber === Order::SUMBER_TOKO ? 'ambil' : null),
                    'select',
                    [
                        '' => 'Pilih cara serah terima',
                        'antar' => 'Diantar kurir',
                        'ambil' => 'Ambil di toko',
                    ],
                ),
                ...($o->status !== 'selesai' ? [
                    $this->field('teknisi_id', 'Teknisi', $o->teknisi_id, 'select', $this->pilihanPekerja('teknisi')),
                ] : []),
                $this->field('kurir_id', 'Kurir', $o->kurir_id, 'select', $this->pilihanPekerja('kurir')),
                $this->field(
                    'estimasi_antar',
                    'Estimasi antar (WITA)',
                    $o->estimasi_antar ? $this->lokal($o->estimasi_antar)->format('Y-m-d\TH:i') : null,
                    'datetime-local',
                ),
                $this->field('serah', 'Serah terima aktual', '', 'select', [
                    '' => 'Belum diserahterimakan',
                    'antar' => 'Sudah diantar',
                    'ambil' => 'Sudah diambil',
                ]),
            ]);
        }

        $voucher = $o->voucher_id
            ? $this->rupiah($o->nilai_voucher).' · '.$this->statusVoucher($o->voucher_dipakai, $o->voucher_berlaku)
            : '—';

        $tanggal = $this->lokal($o->tanggal_masuk)->toDateString();
        $hariIni = CarbonImmutable::today(self::TZ)->toDateString();
        $kembali = array_intersect_key($data, array_flip(['q', 'sumber']));

        if ($tanggal < $hariIni) {
            $kembali += [
                'tab' => 'riwayat',
                'mulai' => $data['mulai'] ?? $tanggal,
                'akhir' => $data['akhir'] ?? $tanggal,
            ];
        }

        return [
            'urlKembali' => route('staff.pesanan', $kembali),
            'detail' => [
                'Nomor pesanan' => $o->nomor_pesanan,
                'Pelanggan' => $o->nama_pemesan ?: $o->nama_pelanggan,
                'Layanan' => $pesanan->items->pluck('service.nama')->filter()->implode(', '),
                'Catatan' => $o->catatan,
                'Status' => ucfirst($o->status),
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
            'forms' => $forms,
        ];
    }
}
