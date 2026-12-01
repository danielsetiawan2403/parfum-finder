<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    public const PAYMENT_PENDING   = 'pending';
    public const PAYMENT_WAITING   = 'waiting_verification';
    public const PAYMENT_PAID      = 'paid';
    public const PAYMENT_REJECTED  = 'rejected';
    public const PAYMENT_EXPIRED   = 'expired';
    public const PAYMENT_CANCELLED = 'cancelled';

    public const STATUS_PENDING_PAYMENT      = 'menunggu_pembayaran';
    public const STATUS_WAITING_VERIFICATION = 'menunggu_verifikasi';
    public const STATUS_PROCESSING           = 'diproses';
    public const STATUS_SHIPPED              = 'dikirim';
    public const STATUS_COMPLETED            = 'selesai';
    public const STATUS_CANCELLED            = 'dibatalkan';

    public const PAYMENT_WINDOW_HOURS = 24;

    public const FULFILLMENT_STATUSES = [
        self::STATUS_PROCESSING => 'Diproses',
        self::STATUS_SHIPPED    => 'Dikirim',
        self::STATUS_COMPLETED  => 'Selesai',
    ];

    protected $fillable = [
        'user_id',
        'order_number',
        'recipient_name',
        'recipient_phone',
        'shipping_address',
        'shipping_notes',
        'total_amount',
        'payment_status',
        'order_status',
        'payment_proof',
        'expires_at',
        'paid_at',
        'verified_by',
        'verified_at',
        'verification_note',
        'status_updated_by',
        'status_updated_at',
        'stock_restored_at',
    ];

    protected $casts = [
        'total_amount'      => 'integer',
        'expires_at'        => 'datetime',
        'paid_at'           => 'datetime',
        'verified_at'       => 'datetime',
        'status_updated_at' => 'datetime',
        'stock_restored_at' => 'datetime',
    ];

    public function getRouteKeyName(): string
    {
        return 'order_number';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    public function statusUpdater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_updated_by')->withTrashed();
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(OrderStatusLog::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * MR-08 & MR-09: Hanya pesanan berstatus paid yang sudah diverifikasi yang dihitung di laporan.
     */
    public function scopeVerifiedPaid(Builder $query): Builder
    {
        return $query
            ->where('payment_status', self::PAYMENT_PAID)
            ->whereNotNull('verified_at');
    }

    public function isOverdue(): bool
    {
        return $this->payment_status === self::PAYMENT_PENDING
            && $this->expires_at !== null
            && $this->expires_at->isPast();
    }

    /**
     * Kembalikan stok parfum secara idempoten (hanya sekali per pesanan, dalam transaksi).
     */
    public function restoreStock(string $reason, ?int $actorId = null): bool
    {
        return DB::transaction(function () use ($reason, $actorId): bool {
            $locked = self::whereKey($this->id)->lockForUpdate()->first();

            if (! $locked || $locked->stock_restored_at !== null) {
                return false;
            }

            $items = $locked->items()->get();

            foreach ($items as $item) {
                if (! $item->perfume_id) {
                    continue;
                }

                $perfume = Perfume::whereKey($item->perfume_id)->lockForUpdate()->first();

                if (! $perfume) {
                    continue;
                }

                $before = (int) $perfume->stock;
                $after  = $before + (int) $item->quantity;

                $perfume->update(['stock' => $after]);

                StockLog::create([
                    'perfume_id'   => $perfume->id,
                    'user_id'      => $actorId,
                    'change'       => (int) $item->quantity,
                    'stock_before' => $before,
                    'stock_after'  => $after,
                    'reason'       => $reason,
                    'created_at'   => now(),
                ]);
            }

            $locked->update(['stock_restored_at' => now()]);
            $this->refresh();

            return true;
        });
    }

    /**
     * Kedaluwarsakan pesanan ini jika pending & melewati batas waktu, lalu kembalikan stoknya.
     */
    public function expireIfOverdue(): bool
    {
        if (! $this->isOverdue()) {
            return false;
        }

        return DB::transaction(function (): bool {
            $locked = self::whereKey($this->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isOverdue()) {
                return false;
            }

            $fromPayment = $locked->payment_status;
            $fromOrder   = $locked->order_status;

            $locked->update([
                'payment_status' => self::PAYMENT_EXPIRED,
                'order_status'   => self::STATUS_CANCELLED,
            ]);

            OrderStatusLog::create([
                'order_id'    => $locked->id,
                'admin_id'    => null,
                'field'       => 'payment_status',
                'from_status' => $fromPayment,
                'to_status'   => self::PAYMENT_EXPIRED,
                'note'        => 'Tagihan kedaluwarsa otomatis karena melewati batas waktu pembayaran.',
                'created_at'  => now(),
            ]);

            if ($fromOrder !== self::STATUS_CANCELLED) {
                OrderStatusLog::create([
                    'order_id'    => $locked->id,
                    'admin_id'    => null,
                    'field'       => 'order_status',
                    'from_status' => $fromOrder,
                    'to_status'   => self::STATUS_CANCELLED,
                    'note'        => 'Pesanan dibatalkan otomatis karena tagihan kedaluwarsa.',
                    'created_at'  => now(),
                ]);
            }

            $locked->restoreStock("Pengembalian stok pesanan {$locked->order_number} (kedaluwarsa)");
            $this->refresh();

            return true;
        });
    }

    /**
     * Kedaluwarsakan semua pesanan pending yang sudah melewati batas waktu bayar.
     */
    public static function expireOverdue(): int
    {
        $overdueOrders = self::query()
            ->where('payment_status', self::PAYMENT_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get();

        $count = 0;

        foreach ($overdueOrders as $order) {
            if ($order->expireIfOverdue()) {
                $count++;
            }
        }

        return $count;
    }

    public function paymentStatusLabel(): string
    {
        return match ($this->payment_status) {
            self::PAYMENT_PENDING   => 'Menunggu Pembayaran',
            self::PAYMENT_WAITING   => 'Menunggu Verifikasi',
            self::PAYMENT_PAID      => 'Sudah Dibayar (Terverifikasi)',
            self::PAYMENT_REJECTED  => 'Pembayaran Ditolak',
            self::PAYMENT_EXPIRED   => 'Kedaluwarsa',
            self::PAYMENT_CANCELLED => 'Dibatalkan',
            default                 => ucfirst((string) $this->payment_status),
        };
    }

    public function orderStatusLabel(): string
    {
        return match ($this->order_status) {
            self::STATUS_PENDING_PAYMENT      => 'Menunggu Pembayaran',
            self::STATUS_WAITING_VERIFICATION => 'Menunggu Verifikasi',
            self::STATUS_PROCESSING           => 'Diproses',
            self::STATUS_SHIPPED              => 'Dikirim',
            self::STATUS_COMPLETED            => 'Selesai',
            self::STATUS_CANCELLED            => 'Dibatalkan',
            default                           => ucfirst((string) $this->order_status),
        };
    }
}
