<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderLocationLog extends Model
{
    protected $table = 'order_location_logs';

    public const UPDATED_AT = null;

    protected $fillable = [
        'order_id',
        'posisi_dari',
        'posisi_ke',
        'aksi',
        'dilakukan_oleh',
        'kurir_id',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function pelaku(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dilakukan_oleh');
    }

    public function kurir(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'kurir_id');
    }
}
