<?php

namespace App\Http\Controllers\Staff;

use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Response;

class CourierController extends StaffController
{
    public function index(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->authorizeView($request, 'kurir')) {
            return $redirect;
        }

        $data = $request->validate([
            'filter' => ['nullable', Rule::in(['semua', 'jemput_cabang', 'ke_pusat', 'antar_cabang', 'menuju_cabang'])],
            'q' => ['nullable', 'string', 'max:30'],
        ]);

        $filter = $data['filter'] ?? 'semua';
        $q = trim((string) ($data['q'] ?? ''));

        $activeStatuses = [Order::STATUS_DIPROSES];
        $sekarangWita = CarbonImmutable::now(self::TZ);
        $batasEnamJam = $sekarangWita->addHours(self::BATAS_MENDEKATI_DEADLINE_JAM);

        $orders = Order::query()
            ->with([
                'branch:id,nama,alamat,is_pusat',
                'customer:id,nama,no_telepon',
                'shoes',
                'items.service:id,nama',
                'items.shoe:id,label_sepatu,urutan',
                'locationLogs.pelaku:id,name',
            ])
            ->whereIn('status', $activeStatuses)
            ->whereIn('posisi_barang', [
                Order::POSISI_DI_CABANG_MASUK,
                Order::POSISI_MENUJU_PUSAT,
                Order::POSISI_DI_PUSAT,
                Order::POSISI_MENUJU_CABANG,
            ])
            ->where(fn ($query) => $query
                ->whereNull('branch_id')
                ->orWhereHas('branch', fn ($branch) => $branch->where('is_pusat', false)))
            ->when($q !== '', fn ($query) => $query->where('nomor_pesanan', $q))
            ->get()
            ->map(function (Order $order) use ($sekarangWita, $batasEnamJam): array {
                $estimasiRaw = $order->items->every(fn ($item) => $item->estimasi_selesai !== null)
                    ? $order->items->max('estimasi_selesai')
                    : null;

                $deadlineKey = null;
                $estimasiSort = PHP_INT_MAX;

                if ($estimasiRaw) {
                    $batas = $this->lokal($estimasiRaw);
                    $estimasiSort = $batas->getTimestamp();

                    if ($batas->lessThan($sekarangWita)) {
                        $deadlineKey = 'lewat';
                    } elseif ($batas->lessThanOrEqualTo($batasEnamJam)) {
                        $deadlineKey = 'mendekati';
                    } else {
                        $deadlineKey = 'aman';
                    }
                }

                $belum = $order->unfinishedItems();
                $semuaSelesai = $order->items->isNotEmpty() && $belum->isEmpty();

                return [
                    'id' => $order->id,
                    'nomor_pesanan' => $order->nomor_pesanan,
                    'pelanggan' => $order->nama_pemesan ?: ($order->customer?->nama ?? 'Pelanggan'),
                    'cabang' => $order->branch?->nama ?? 'Cabang belum ditetapkan',
                    'alamat_cabang' => $order->branch?->alamat,
                    'status' => $order->status,
                    'status_label' => Order::labelStatus($order->status),
                    'posisi_barang' => $order->posisi_barang,
                    'posisi_label' => Order::labelPosisi($order->posisi_barang),
                    'estimasi_selesai' => $this->waktu($estimasiRaw),
                    'estimasi_sort' => $estimasiSort,
                    'deadline_key' => $deadlineKey,
                    'deadline_label' => $this->labelStatusDeadline($deadlineKey),
                    'jumlah_sepatu' => max(1, $order->shoes->count()),
                    'jumlah_treatment' => $order->items->count(),
                    'semua_selesai' => $semuaSelesai,
                    'belum_selesai_summary' => $order->unfinishedItemsSummary(),
                    'shoes' => $this->groupOrderShoes($order, includeLogs: false),
                    'tanggal_masuk_sort' => $order->tanggal_masuk?->getTimestamp() ?? 0,
                ];
            })
            ->sort(fn (array $a, array $b) => [$a['estimasi_sort'], $a['tanggal_masuk_sort'], $a['id']] <=> [$b['estimasi_sort'], $b['tanggal_masuk_sort'], $b['id']])
            ->values();

        $summary = [
            'jemput_cabang' => $orders->where('posisi_barang', Order::POSISI_DI_CABANG_MASUK)->count(),
            'ke_pusat' => $orders->where('posisi_barang', Order::POSISI_MENUJU_PUSAT)->count(),
            'antar_cabang' => $orders->where('posisi_barang', Order::POSISI_DI_PUSAT)->where('semua_selesai', true)->count(),
            'menuju_cabang' => $orders->where('posisi_barang', Order::POSISI_MENUJU_CABANG)->count(),
        ];

        $filtered = $orders->filter(function (array $item) use ($filter): bool {
            return match ($filter) {
                'jemput_cabang' => $item['posisi_barang'] === Order::POSISI_DI_CABANG_MASUK,
                'ke_pusat' => $item['posisi_barang'] === Order::POSISI_MENUJU_PUSAT,
                'antar_cabang' => $item['posisi_barang'] === Order::POSISI_DI_PUSAT && $item['semua_selesai'],
                'menuju_cabang' => $item['posisi_barang'] === Order::POSISI_MENUJU_CABANG,
                default => $item['posisi_barang'] !== Order::POSISI_DI_PUSAT || $item['semua_selesai'],
            };
        })->values();

        return $this->renderStaff($request, 'kurir', [
            'filter' => $filter,
            'q' => $q,
            'summary' => $summary,
            'orders' => $filtered,
            'urls' => [
                'index' => route('staff.kurir'),
                'posisi' => route('staff.pesanan.posisi'),
            ],
        ], 'KurirStaf');
    }
}
