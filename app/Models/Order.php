<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Order extends Model
{
    public static function buatDenganNomorUnik(Customer $customer, array $attributes): self
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                return DB::transaction(fn () => $customer->orders()->create([
                    ...$attributes,
                    'nomor_pesanan' => (string) random_int(10_000_000, 99_999_999),
                ]));
            } catch (UniqueConstraintViolationException $error) {
                $detail = (string) ($error->errorInfo[2] ?? '');

                if (
                    ! str_contains($detail, 'uq_orders_nomor_pesanan')
                    && ! str_contains($detail, 'orders.nomor_pesanan')
                ) {
                    throw $error;
                }
            }
        }

        throw ValidationException::withMessages([
            'service_id' => 'Nomor pesanan belum berhasil dibuat. Coba lagi.',
        ]);
    }

    protected $table = 'orders';

    public const SUMBER_TOKO = 'toko';

    public const SUMBER_ONLINE = 'online';

    public const STATUS_DIPESAN = 'dipesan';

    public const STATUS_DIPROSES = 'diproses';

    public const STATUS_DIANTAR = 'diantar';

    public const STATUS_SELESAI = 'selesai';

    public const STATUS_DIBATALKAN = 'dibatalkan';

    public const POSISI_DI_CABANG_MASUK = 'di_cabang_masuk';

    public const POSISI_MENUJU_PUSAT = 'menuju_pusat';

    public const POSISI_DI_PUSAT = 'di_pusat';

    public const POSISI_MENUJU_CABANG = 'menuju_cabang';

    public const POSISI_DI_CABANG_SIAP = 'di_cabang_siap';

    public const POSISI_LIST = [
        self::POSISI_DI_CABANG_MASUK,
        self::POSISI_MENUJU_PUSAT,
        self::POSISI_DI_PUSAT,
        self::POSISI_MENUJU_CABANG,
        self::POSISI_DI_CABANG_SIAP,
    ];

    public const BAYAR_BELUM = 'belum_bayar';

    public const BAYAR_MENUNGGU = 'menunggu';

    public const BAYAR_LUNAS = 'lunas';

    public const BAYAR_KADALUARSA = 'kadaluarsa';

    public const BAYAR_GAGAL = 'gagal';

    protected $attributes = [
        'status_pembayaran' => self::BAYAR_BELUM,
    ];

    public static function labelStatus(string $status): string
    {
        return match ($status) {
            self::STATUS_DIPESAN => 'Dipesan',
            self::STATUS_DIPROSES => 'Diproses',
            self::STATUS_DIANTAR => 'Sedang diantar',
            self::STATUS_SELESAI => 'Selesai',
            self::STATUS_DIBATALKAN => 'Dibatalkan',
            default => ucfirst($status),
        };
    }

    public static function labelPosisi(?string $posisi): string
    {
        return match ($posisi) {
            self::POSISI_DI_CABANG_MASUK => 'Di Cabang – Menunggu Kurir',
            self::POSISI_MENUJU_PUSAT => 'Dibawa Kurir ke Pusat',
            self::POSISI_DI_PUSAT => 'Di Pusat Pettarani',
            self::POSISI_MENUJU_CABANG => 'Dibawa Kurir ke Cabang',
            self::POSISI_DI_CABANG_SIAP => 'Tiba di Cabang – Siap Diambil',
            default => $posisi ? ucfirst(str_replace('_', ' ', $posisi)) : '—',
        };
    }

    public static function labelStatusPembayaran(?string $status): string
    {
        return match ($status ?: self::BAYAR_BELUM) {
            self::BAYAR_BELUM => 'Belum Dibayar',
            self::BAYAR_MENUNGGU => 'Menunggu Pembayaran',
            self::BAYAR_LUNAS => 'Lunas',
            self::BAYAR_KADALUARSA => 'Kedaluwarsa',
            self::BAYAR_GAGAL => 'Gagal / Dibatalkan',
            default => ucfirst(str_replace('_', ' ', (string) $status)),
        };
    }

    public static function labelMetodePembayaran(?string $metode): string
    {
        if (! $metode) {
            return '—';
        }

        return match (strtolower($metode)) {
            'tunai', 'cash' => 'Tunai di Kasir',
            'qris' => 'QRIS',
            'gopay' => 'GoPay',
            'shopeepay' => 'ShopeePay',
            'dana' => 'DANA',
            'bank_transfer', 'va' => 'Transfer Virtual Account',
            'echannel' => 'Mandiri Bill Payment',
            'permata' => 'Permata Virtual Account',
            'bca_va' => 'BCA Virtual Account',
            'bni_va' => 'BNI Virtual Account',
            'bri_va' => 'BRI Virtual Account',
            'cstore' => 'Gerai Retail (Alfamart / Indomaret)',
            'credit_card' => 'Kartu Kredit / Debit',
            'akulaku', 'kredivo' => ucfirst($metode),
            default => ucwords(str_replace('_', ' ', $metode)),
        };
    }

    protected $fillable = [
        'nomor_pesanan',
        'customer_id',
        'branch_id',
        'posisi_barang',
        'sumber',
        'status',
        'nama_pemesan',
        'alamat_pemesan',
        'no_telepon_pemesan',
        'catatan',
        'jadwal_antar',
        'tanggal_masuk',
        'dibuat_oleh',
        'kode_tracking',
        'diterima_pada',
        'diterima_oleh',
        'diambil_pada',
        'diambil_oleh',
        'teknisi_id',
        'kurir_id',
        'estimasi_antar',
        'diantar_pada',
        'metode_serah_terima',
        'status_pembayaran',
        'metode_pembayaran',
        'dibayar_pada',
        'dibayar_oleh',
    ];

    protected function casts(): array
    {
        return [
            'jadwal_antar' => 'date',
            'tanggal_masuk' => 'datetime',
            'diterima_pada' => 'datetime',
            'diambil_pada' => 'datetime',
            'estimasi_antar' => 'datetime',
            'diantar_pada' => 'datetime',
            'dibayar_pada' => 'datetime',
        ];
    }

    // Relasi

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function penerima(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diterima_oleh');
    }

    public function pengambil(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diambil_oleh');
    }

    public function teknisi(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'teknisi_id');
    }

    public function kurir(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'kurir_id');
    }

    public function shoes(): HasMany
    {
        return $this->hasMany(OrderShoe::class)->orderBy('urutan')->orderBy('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function locationLogs(): HasMany
    {
        return $this->hasMany(OrderLocationLog::class)->orderBy('created_at')->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('id');
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public function pembayar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibayar_oleh');
    }

    // Scope

    public function scopeOnline(Builder $query): Builder
    {
        return $query->where('sumber', self::SUMBER_ONLINE);
    }

    public function scopeToko(Builder $query): Builder
    {
        return $query->where('sumber', self::SUMBER_TOKO);
    }

    public function scopeStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    public function metodeSerahTerima(): ?string
    {
        return $this->metode_serah_terima ?? match (true) {
            $this->diantar_pada !== null => 'antar',
            $this->diambil_pada !== null => 'ambil',
            default => null,
        };
    }

    // Helper

    public function sudahDiterima(): bool
    {
        return $this->diterima_pada !== null;
    }

    public function sudahDiambil(): bool
    {
        return $this->diambil_pada !== null;
    }

    /**
     * @return Collection<int, OrderItem>
     */
    public function unfinishedItems(): Collection
    {
        $items = $this->relationLoaded('items')
            ? $this->items
            : $this->items()->with(['service', 'shoe'])->get();

        return $items->filter(
            fn (OrderItem $item): bool => $item->status_pengerjaan !== OrderItem::STATUS_SELESAI,
        )->values();
    }

    public function unfinishedItemsSummary(): string
    {
        return $this->unfinishedItems()
            ->map(function (OrderItem $item): string {
                $shoe = $item->shoe?->label_sepatu ?? 'Sepatu 1';
                $service = $item->service?->nama ?? 'Layanan';

                return sprintf(
                    '%s - %s (%s)',
                    $shoe,
                    $service,
                    OrderItem::labelStatusPengerjaan($item->status_pengerjaan),
                );
            })
            ->implode(', ');
    }

    /**
     * Total harga seluruh item pesanan.
     * Jika relasi items sudah di-load, hitung dari koleksi (tanpa query tambahan).
     */
    public function getTotalHargaAttribute(): string
    {
        $total = $this->relationLoaded('items')
            ? $this->items->sum('harga')
            : $this->items()->sum('harga');

        return number_format((float) $total, 2, '.', '');
    }
}
