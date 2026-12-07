<?php

namespace App\Services\Staff;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderWorkflowService
{
    public const POSISI_TRANSISI = [
        Order::POSISI_DI_CABANG_MASUK => [Order::POSISI_MENUJU_PUSAT, Order::POSISI_DI_PUSAT],
        Order::POSISI_MENUJU_PUSAT => [Order::POSISI_DI_PUSAT],
        Order::POSISI_DI_PUSAT => [Order::POSISI_MENUJU_CABANG, Order::POSISI_DI_CABANG_SIAP],
        Order::POSISI_MENUJU_CABANG => [Order::POSISI_DI_CABANG_SIAP],
        Order::POSISI_DI_CABANG_SIAP => [],
    ];

    public function ensureAllTreatmentsFinished(Order $order, string $field = 'posisi_barang'): void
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
     * @param  array<string, mixed>  $data
     */
    public function updateItemStatus(array $data, User $user): void
    {
        DB::transaction(function () use ($data, $user): void {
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
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePosition(array $data, User $user): void
    {
        DB::transaction(function () use ($data, $user): void {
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
                $this->ensureAllTreatmentsFinished($order, 'posisi_barang');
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
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function returnToCenter(array $data, User $user): int
    {
        return DB::transaction(function () use ($data, $user): int {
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
    }

    private function pastikan(bool $ok, string $field, string $pesan): void
    {
        if (! $ok) {
            throw ValidationException::withMessages([$field => $pesan]);
        }
    }
}
