<?php

namespace App\Services\Staff;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderManagementService
{
    public const TZ = 'Asia/Makassar';

    public const TRANSISI = [
        Order::STATUS_DIPESAN => [Order::STATUS_DIPESAN, Order::STATUS_DIPROSES, Order::STATUS_DIBATALKAN],
        Order::STATUS_DIPROSES => [Order::STATUS_DIPROSES, Order::STATUS_DIANTAR, Order::STATUS_SELESAI, Order::STATUS_DIBATALKAN],
        Order::STATUS_DIANTAR => [Order::STATUS_DIANTAR, Order::STATUS_SELESAI],
        Order::STATUS_SELESAI => [Order::STATUS_SELESAI],
        Order::STATUS_DIBATALKAN => [Order::STATUS_DIBATALKAN],
    ];

    public function __construct(private readonly OrderWorkflowService $workflow) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createStoreOrder(array $data, User $user): Order
    {
        return DB::transaction(function () use ($data, $user): Order {
            $shoeGroups = $this->resolveStoreShoeGroups($data);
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
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateOrder(array $data, Request $request, User $user): void
    {
        DB::transaction(function () use ($data, $request, $user): void {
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
                    $this->workflow->ensureAllTreatmentsFinished($o, 'status');
                }

                if ($estimasiSelesai && ! $o->diterima_pada) {
                    $o->diterima_pada = $sekarang;
                    $o->diterima_oleh = $user->id;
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
                            'dicatat_oleh' => $user->id,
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
                $o->diambil_oleh = $user->id;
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
                    'dilakukan_oleh' => $user->id,
                    'catatan' => 'Otomatis diperbarui saat pesanan selesai.',
                ]);
            }
        }, attempts: 3);
    }

    /**
     * @return array<string, string>
     */
    public function availableOrderStatuses(string $statusSaatIni, ?string $metode): array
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

    private function waktuSimpan(CarbonImmutable $value): string
    {
        return $value->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    private function rupiah(mixed $nilai): string
    {
        return 'Rp '.number_format((float) $nilai, 2, ',', '.');
    }

    private function pastikan(bool $ok, string $field, string $pesan): void
    {
        if (! $ok) {
            throw ValidationException::withMessages([$field => $pesan]);
        }
    }
}
