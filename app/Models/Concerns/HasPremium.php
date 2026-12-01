<?php

namespace App\Models\Concerns;

use App\Models\ChatMessage;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tambahkan ke model User: `use HasPremium;`
 * Premium = admin, atau punya langganan berstatus paid yang sudah diverifikasi admin dan belum kedaluwarsa.
 */
trait HasPremium
{
    protected ?Subscription $activeSubscriptionCache = null;
    protected bool $activeSubscriptionLoaded = false;

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function chatMessages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    // Apakah ada balasan admin yang belum dibaca user (untuk titik merah lonceng).
    public function hasUnreadChat(): bool
    {
        return $this->chatMessages()
            ->where('sender', 'admin')
            ->whereNull('read_at')
            ->exists();
    }

    public function activeSubscription(): ?Subscription
    {
        if (! $this->activeSubscriptionLoaded) {
            $this->activeSubscriptionCache = $this->subscriptions()
                ->verifiedPaid()
                ->where('ends_at', '>', now())
                ->latest('ends_at')
                ->first();

            $this->activeSubscriptionLoaded = true;
        }

        return $this->activeSubscriptionCache;
    }

    public function clearPremiumCache(): void
    {
        $this->activeSubscriptionLoaded = false;
        $this->activeSubscriptionCache = null;
    }

    public function isPremium(): bool
    {
        return $this->role === 'admin' || $this->activeSubscription() !== null;
    }

    /**
     * Cek apakah langganan aktif akan berakhir dalam $days hari ke depan.
     */
    public function isPremiumExpiringSoon(int $days = 7): bool
    {
        if ($this->role === 'admin') {
            return false;
        }

        $active = $this->activeSubscription();

        return $active !== null
            && $active->ends_at !== null
            && $active->ends_at->isFuture()
            && $active->ends_at->lte(now()->addDays($days));
    }
}
