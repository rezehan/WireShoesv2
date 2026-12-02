<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderItem extends Model
{
    protected $table = 'order_items';

    public const STATUS_ANTRE = 'antre';

    public const STATUS_DIKERJAKAN = 'dikerjakan';

    public const STATUS_SELESAI = 'selesai';

    public const STATUS_RETUR = 'retur';

    public const STATUS_PENGERJAAN_LIST = [
        self::STATUS_ANTRE,
        self::STATUS_DIKERJAKAN,
        self::STATUS_SELESAI,
        self::STATUS_RETUR,
    ];

    public static function labelStatusPengerjaan(?string $status): string
    {
        return match ($status) {
            self::STATUS_ANTRE => 'Antre',
            self::STATUS_DIKERJAKAN => 'Dikerjakan',
            self::STATUS_SELESAI => 'Selesai',
            self::STATUS_RETUR => 'Retur',
            default => $status ? ucfirst($status) : 'Antre',
        };
    }

    public static function workStatusFor(string $statusPengerjaan): WorkStatus
    {
        $urutan = match ($statusPengerjaan) {
            self::STATUS_ANTRE => 1,
            self::STATUS_DIKERJAKAN => 2,
            self::STATUS_SELESAI => 3,
            self::STATUS_RETUR => 4,
            default => 1,
        };

        return WorkStatus::firstOrCreate(
            ['nama' => self::labelStatusPengerjaan($statusPengerjaan)],
            ['urutan' => $urutan],
        );
    }

    protected $fillable = [
        'order_id',
        'order_shoe_id',
        'service_id',
        'warna',
        'catatan',
        'harga',
        'status_id',
        'status_pengerjaan',
        'teknisi_id',
        'estimasi_selesai',
        'tanggal_selesai',
    ];

    protected function casts(): array
    {
        return [
            'harga' => 'decimal:2',
            'estimasi_selesai' => 'datetime',
            'tanggal_selesai' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function shoe(): BelongsTo
    {
        return $this->belongsTo(OrderShoe::class, 'order_shoe_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(WorkStatus::class, 'status_id');
    }

    public function teknisi(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'teknisi_id');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(OrderItemStatusLog::class)->orderBy('created_at');
    }
}
