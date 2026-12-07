<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\WorkStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OnlineOrderController extends Controller
{
    private const LAYANAN = Service::LAYANAN_BAWAAN;

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->isPelanggan(), 403);

        if (Service::query()->exists()) {
            $services = Service::aktif()
                ->orderBy('nama')
                ->get()
                ->map(fn (Service $service): array => [
                    'id' => $service->id,
                    'key' => null,
                    'nama' => $service->nama,
                    'harga' => $service->hargaMinimum(),
                    'estimasi_hari' => $service->estimasi_hari,
                    'deskripsi' => $service->deskripsi,
                ])
                ->values();
        } else {
            $services = collect(self::LAYANAN)
                ->map(fn (array $pilihan, string $key): array => [
                    'id' => null,
                    'key' => $key,
                    'nama' => $pilihan['nama'],
                    'harga' => (float) $pilihan['harga'],
                    'estimasi_hari' => $pilihan['estimasi_hari'],
                    'deskripsi' => null,
                ])
                ->values();
        }

        $branches = Branch::aktif()
            ->orderByDesc('is_pusat')
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'alamat', 'is_pusat']);

        return Inertia::render('LayananView', [
            'services' => $services,
            'branches' => $branches,
            'customer' => [
                'name' => Str::limit($user->name, 100, ''),
                'address' => $user->alamat,
                'phone' => $user->customer?->no_telepon,
            ],
            'prefill' => [
                'label_sepatu' => Str::limit((string) $request->query('label_sepatu', ''), 100, ''),
                'warna' => Str::limit((string) $request->query('warna', ''), 50, ''),
                'catatan' => Str::limit((string) $request->query('catatan', ''), 500, ''),
                'treatment' => Str::limit((string) $request->query('treatment', ''), 60, ''),
            ],
            'orderNumber' => $request->session()->get('order_number'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isPelanggan(), 403);

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'alamat' => ['required', 'string', 'max:255'],
            'no_telepon' => ['required', 'string', 'max:20', 'regex:/^[+0-9][0-9 ()-]*$/'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('aktif', true)],
            'layanan' => ['required_without_all:service_id,sepatu', 'nullable', 'string', Rule::in(array_keys(self::LAYANAN))],
            'service_id' => ['required_without_all:layanan,sepatu', 'nullable', 'integer', 'min:1'],
            'sepatu' => ['required_without_all:layanan,service_id', 'nullable', 'array', 'min:1', 'max:20'],
            'sepatu.*.label_sepatu' => ['required', 'string', 'max:100'],
            'sepatu.*.warna' => ['nullable', 'string', 'max:50'],
            'sepatu.*.catatan' => ['nullable', 'string', 'max:500'],
            'sepatu.*.service_ids' => ['nullable', 'array', 'min:1'],
            'sepatu.*.service_ids.*' => ['integer', 'min:1'],
            'sepatu.*.layanan_keys' => ['nullable', 'array', 'min:1'],
            'sepatu.*.layanan_keys.*' => ['string', Rule::in(array_keys(self::LAYANAN))],
            'metode_serah_terima' => ['required', Rule::in(['antar', 'ambil'])],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ], [
            'metode_serah_terima.required' => 'Pilih cara serah terima.',
            'metode_serah_terima.in' => 'Pilih cara serah terima yang tersedia.',
        ]);

        $order = DB::transaction(function () use ($data, $user): Order {
            $shoeGroups = $this->resolveShoeGroups($data);
            $statusId = WorkStatus::firstOrCreate(['nama' => 'Dipesan'], ['urutan' => 1])->id;
            $branch = isset($data['branch_id'])
                ? Branch::aktif()->find($data['branch_id'])
                : Branch::aktif()->cabang()->orderBy('id')->first();

            $posisiAwal = $branch?->is_pusat
                ? Order::POSISI_DI_PUSAT
                : Order::POSISI_DI_CABANG_MASUK;

            $customer = $user->ensureCustomer();

            Customer::query()
                ->whereKey($customer->id)
                ->whereNull('no_telepon')
                ->update(['no_telepon' => $data['no_telepon']]);

            $order = Order::buatDenganNomorUnik($customer, [
                'branch_id' => $branch?->id,
                'posisi_barang' => $posisiAwal,
                'sumber' => Order::SUMBER_ONLINE,
                'tanggal_masuk' => now(),
                'status' => Order::STATUS_DIPESAN,
                'nama_pemesan' => $data['nama'],
                'alamat_pemesan' => $data['alamat'],
                'no_telepon_pemesan' => $data['no_telepon'],
                'metode_serah_terima' => $data['metode_serah_terima'],
                'catatan' => $data['catatan'] ?? null,
                'dibuat_oleh' => $user->id,
            ]);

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
                        'status_id' => $statusId,
                        'status_pengerjaan' => OrderItem::STATUS_ANTRE,
                    ]);

                    $item->statusLogs()->create([
                        'status_id' => $statusId,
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
                    ? 'Pesanan online masuk melalui '.$branch->nama.'.'
                    : 'Pesanan online dibuat.',
            ]);

            return $order;
        }, attempts: 3);

        return redirect()->route('services.index')->with('order_number', $order->nomor_pesanan);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array{label_sepatu: string, warna: ?string, catatan: ?string, services: array<int, Service>}>
     */
    private function resolveShoeGroups(array $data): array
    {
        if (! empty($data['sepatu'])) {
            $groups = [];

            foreach ($data['sepatu'] as $idx => $entry) {
                $services = [];

                foreach ($entry['service_ids'] ?? [] as $serviceId) {
                    $services[] = $this->findActiveServiceById((int) $serviceId, 'sepatu.'.$idx.'.service_ids');
                }

                foreach ($entry['layanan_keys'] ?? [] as $key) {
                    $services[] = $this->findOrCreateDefaultService($key);
                }

                if ($services === []) {
                    throw ValidationException::withMessages([
                        'sepatu.'.$idx.'.service_ids' => 'Pilih minimal satu treatment untuk '.$entry['label_sepatu'].'.',
                    ]);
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

        if (isset($data['layanan'])) {
            $service = $this->findOrCreateDefaultService($data['layanan']);
        } else {
            $service = $this->findActiveServiceById((int) $data['service_id'], 'service_id');
        }

        return [[
            'label_sepatu' => 'Sepatu 1',
            'warna' => null,
            'catatan' => null,
            'services' => [$service],
        ]];
    }

    private function findActiveServiceById(int $serviceId, string $errorField): Service
    {
        $service = Service::aktif()->lockForUpdate()->find($serviceId);

        if (! $service?->aktif) {
            throw ValidationException::withMessages([
                $errorField => 'Layanan sudah tidak tersedia. Pilih layanan lain.',
            ]);
        }

        return $service;
    }

    private function findOrCreateDefaultService(string $key): Service
    {
        $pilihan = self::LAYANAN[$key];

        $service = Service::query()->lockForUpdate()->firstOrCreate(
            ['nama' => $pilihan['nama']],
            [...$pilihan, 'aktif' => true],
        );

        if (! $service->aktif) {
            throw ValidationException::withMessages([
                'service_id' => 'Layanan sudah tidak tersedia. Pilih layanan lain.',
            ]);
        }

        return $service;
    }
}
