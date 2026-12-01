<?php

namespace App\Models;

use App\Models\Concerns\HasPremium;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'username', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token', 'email_verification_code'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    // HasPremium berisi logika premium (method isPremium())
    // SoftDeletes: akun yang dihapus admin hanya ditandai (kolom deleted_at), tidak benar-benar dihapus,
    // jadi riwayat pembayarannya tetap ada untuk laporan dan user tidak bisa login lagi.
    use HasFactory, Notifiable, HasPremium, SoftDeletes;

    protected ?int $cartCountCache = null;

    /**
     * Cek apakah user ini adalah admin.
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Cek apakah akun masih aktif (tidak sedang dinonaktifkan sementara oleh admin).
     */
    public function isActive(): bool
    {
        return (bool) ($this->is_active ?? true);
    }

    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    /**
     * Total jumlah item di keranjang belanja customer (untuk badge di navbar).
     */
    public function cartItemCount(): int
    {
        if ($this->cartCountCache === null) {
            $cart = $this->cart()->first();
            $this->cartCountCache = $cart ? (int) $cart->items()->sum('quantity') : 0;
        }

        return $this->cartCountCache;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at'             => 'datetime',
            'email_verification_expires_at' => 'datetime',
            'password'                      => 'hashed',
            'is_active'                     => 'boolean',
            'deactivated_at'                => 'datetime',
            'last_seen_at'                  => 'datetime',
            'last_chat_email_notified_at'   => 'datetime',
        ];
    }
}
