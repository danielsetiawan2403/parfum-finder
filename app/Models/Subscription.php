<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    public const STATUS_PENDING  = 'pending';
    public const STATUS_WAITING  = 'waiting_verification';
    public const STATUS_PAID     = 'paid';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_EXPIRED  = 'expired';
    public const STATUS_CANCELLED = 'cancelled';

    public const PAYMENT_WINDOW_HOURS = 24;

    /**
     * Daftar paket Premium. Ubah harga atau durasi di sini.
     */
    public const PLANS = [
        '1-bulan' => ['label' => '1 Bulan', 'months' => 1,  'price' => 29000],
        '6-bulan' => ['label' => '6 Bulan', 'months' => 6,  'price' => 129000],
        '1-tahun' => ['label' => '1 Tahun', 'months' => 12, 'price' => 199000],
    ];

    protected $fillable = [
        'user_id',
        'invoice',
        'plan',
        'label',
        'months',
        'price',
        'status',
        'payment_proof',
        'expires_at',
        'paid_at',
        'starts_at',
        'ends_at',
        'verified_by',
        'verified_at',
        'verification_note',
        'expiry_reminded_at',
    ];

    protected $casts = [
        'paid_at'            => 'datetime',
        'starts_at'          => 'datetime',
        'ends_at'            => 'datetime',
        'expires_at'         => 'datetime',
        'verified_at'        => 'datetime',
        'expiry_reminded_at' => 'datetime',
    ];

    // URL pembayaran memakai nomor invoice, bukan id.
    public function getRouteKeyName(): string
    {
        return 'invoice';
    }

    public function user(): BelongsTo
    {
        // withTrashed: pembayaran dari akun yang sudah dihapus tetap menampilkan nama pemiliknya.
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    /**
     * MR-01: Hanya tagihan paid yang sudah diverifikasi admin yang valid & dihitung di laporan.
     */
    public function scopeVerifiedPaid(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_PAID)
            ->whereNotNull('verified_at');
    }

    /**
     * Cek apakah tagihan pending ini sudah melewati batas waktu bayar.
     */
    public function isOverdue(): bool
    {
        return $this->status === self::STATUS_PENDING
            && $this->expires_at !== null
            && $this->expires_at->isPast();
    }

    /**
     * Tandai tagihan ini kedaluwarsa jika sudah melewati batas waktu.
     */
    public function expireIfOverdue(): bool
    {
        if (! $this->isOverdue()) {
            return false;
        }

        $this->update(['status' => self::STATUS_EXPIRED]);

        return true;
    }

    /**
     * Kedaluwarsakan semua tagihan pending yang melewati batas waktu (MR-04).
     */
    public static function expireOverdue(): int
    {
        return self::query()
            ->where('status', self::STATUS_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['status' => self::STATUS_EXPIRED]);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING   => 'Menunggu Pembayaran',
            self::STATUS_WAITING   => 'Menunggu Verifikasi',
            self::STATUS_PAID      => ($this->ends_at && $this->ends_at->isFuture()) ? 'Aktif' : 'Berakhir',
            self::STATUS_REJECTED  => 'Ditolak',
            self::STATUS_EXPIRED   => 'Kedaluwarsa',
            self::STATUS_CANCELLED => 'Dibatalkan',
            default                => ucfirst((string) $this->status),
        };
    }
}
