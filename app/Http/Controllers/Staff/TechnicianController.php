<?php

namespace App\Http\Controllers\Staff;

use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Response;

class TechnicianController extends StaffController
{
    public function index(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->authorizeView($request, 'teknisi')) {
            return $redirect;
        }

        $data = $request->validate([
            'filter' => ['nullable', Rule::in(['semua', 'mepet', 'retur', 'siap_kirim', 'menuju_pusat'])],
            'q' => ['nullable', 'string', 'max:30'],
        ]);

        $filter = $data['filter'] ?? 'semua';
        $q = trim((string) ($data['q'] ?? ''));

        $activeStatuses = [Order::STATUS_DIPROSES];
        $sekarangWita = CarbonImmutable::now(self::TZ);
        $batasEnamJam = $sekarangWita->addHours(self::BATAS_MENDEKATI_DEADLINE_JAM);

        $orders = Order::query()
            ->with([
                'branch:id,nama,is_pusat',
                'customer:id,nama,no_telepon',
                'shoes',
                'items.service:id,nama',
                'items.shoe:id,label_sepatu,urutan',
                'items.teknisi:id,nama',
                'items.statusLogs.status',
                'items.statusLogs.pencatat',
            ])
            ->whereIn('status', $activeStatuses)
            ->whereIn('posisi_barang', [Order::POSISI_DI_PUSAT, Order::POSISI_MENUJU_PUSAT])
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
                $adaRetur = $order->items->contains(fn ($item) => $item->status_pengerjaan === 'retur');
                $siapKirim = $order->posisi_barang === Order::POSISI_DI_PUSAT
                    && $order->items->isNotEmpty()
                    && $belum->isEmpty();

                return [
                    'id' => $order->id,
                    'nomor_pesanan' => $order->nomor_pesanan,
                    'pelanggan' => $order->nama_pemesan ?: ($order->customer?->nama ?? 'Pelanggan'),
                    'cabang' => $order->branch?->nama ?? 'Tanpa cabang',
                    'cabang_is_pusat' => (bool) $order->branch?->is_pusat,
                    'status' => $order->status,
                    'status_label' => Order::labelStatus($order->status),
                    'posisi_barang' => $order->posisi_barang,
                    'posisi_label' => Order::labelPosisi($order->posisi_barang),
                    'estimasi_selesai' => $this->waktu($estimasiRaw),
                    'estimasi_sort' => $estimasiSort,
                    'deadline_key' => $deadlineKey,
                    'deadline_label' => $this->labelStatusDeadline($deadlineKey),
                    'ada_retur' => $adaRetur,
                    'siap_kirim' => $siapKirim,
                    'belum_selesai_summary' => $order->unfinishedItemsSummary(),
                    'bisa_update_treatment' => $order->posisi_barang === Order::POSISI_DI_PUSAT
                        && $order->status !== Order::STATUS_DIPESAN,
                    'shoes' => $this->groupOrderShoes($order, includeLogs: true),
                    'tanggal_masuk_sort' => $order->tanggal_masuk?->getTimestamp() ?? 0,
                ];
            })
            ->sort(fn (array $a, array $b) => [$a['estimasi_sort'], $a['tanggal_masuk_sort'], $a['id']] <=> [$b['estimasi_sort'], $b['tanggal_masuk_sort'], $b['id']])
            ->values();

        $summary = [
            'di_pusat' => $orders->where('posisi_barang', Order::POSISI_DI_PUSAT)->count(),
            'mepet' => $orders->where('posisi_barang', Order::POSISI_DI_PUSAT)
                ->whereIn('deadline_key', ['mendekati', 'lewat'])
                ->count(),
            'retur' => $orders->where('posisi_barang', Order::POSISI_DI_PUSAT)
                ->where('ada_retur', true)
                ->count(),
            'siap_kirim' => $orders->where('siap_kirim', true)->count(),
            'menuju_pusat' => $orders->where('posisi_barang', Order::POSISI_MENUJU_PUSAT)->count(),
        ];

        $filtered = $orders->filter(function (array $item) use ($filter): bool {
            return match ($filter) {
                'mepet' => $item['posisi_barang'] === Order::POSISI_DI_PUSAT && in_array($item['deadline_key'], ['mendekati', 'lewat'], true),
                'retur' => $item['posisi_barang'] === Order::POSISI_DI_PUSAT && $item['ada_retur'],
                'siap_kirim' => $item['siap_kirim'],
                'menuju_pusat' => $item['posisi_barang'] === Order::POSISI_MENUJU_PUSAT,
                default => $item['posisi_barang'] === Order::POSISI_DI_PUSAT,
            };
        })->values();

        return $this->renderStaff($request, 'teknisi', [
            'filter' => $filter,
            'q' => $q,
            'summary' => $summary,
            'orders' => $filtered,
            'urls' => [
                'index' => route('staff.teknisi'),
                'itemStatus' => route('staff.pesanan.item.update'),
                'posisi' => route('staff.pesanan.posisi'),
            ],
        ], 'TeknisiStaf');
    }
}
