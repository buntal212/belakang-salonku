<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'owner_id',
    'name',
    'phone',
    'address',
    'logo_path',
    'udev_external_id',
    'udev_customer_id',
    'udev_synced_at',
    'udev_sync_error',
    'receipt_footer_title',
    'receipt_footer_message',
    'is_active',
    'subscription_started_at',
    'subscription_ends_at',
])]
class Salon extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'udev_synced_at' => 'datetime',
            'subscription_started_at' => 'datetime',
            'subscription_ends_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function staff(): HasMany
    {
        return $this->hasMany(User::class, 'salon_id');
    }

    public function pelayananSalons(): HasMany
    {
        return $this->hasMany(PelayananSalon::class, 'salon_id');
    }

    public function cashierPayments(): HasMany
    {
        return $this->hasMany(CashierPayment::class, 'salon_id');
    }

    public function bebanHeaders(): HasMany
    {
        return $this->hasMany(BebanHeader::class, 'salon_id');
    }

    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class, 'salon_id');
    }

    public function hasActiveSubscription(): bool
    {
        return $this->is_active && ($this->subscription_ends_at?->isFuture() ?? false);
    }

    public function logoUrl(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        $version = $this->updated_at?->timestamp ?? 1;

        return url("/api/v1/salons/{$this->id}/logo?v={$version}");
    }
}
