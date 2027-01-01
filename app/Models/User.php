<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'username',
    'role',
    'salon_id',
    'active_salon_id',
    'name',
    'salon_name',
    'email',
    'phone',
    'address',
    'receipt_footer_title',
    'receipt_footer_message',
    'password',
    'pass',
    'flaging',
    'subscription_started_at',
    'subscription_ends_at',
])]
#[Hidden(['password', 'pass', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'pass' => 'string',
            'flaging' => 'boolean',
            'subscription_started_at' => 'datetime',
            'subscription_ends_at' => 'datetime',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->username === 'sa' || $this->role === 'super_admin';
    }

    public function isOwner(): bool
    {
        return ! $this->isSuperAdmin() && ($this->role === 'owner' || $this->role === null);
    }

    public function isKasir(): bool
    {
        return ! $this->isSuperAdmin() && $this->role === 'kasir';
    }

    public function ownedSalons(): HasMany
    {
        return $this->hasMany(Salon::class, 'owner_id');
    }

    public function activeSalon(): BelongsTo
    {
        return $this->belongsTo(Salon::class, 'active_salon_id');
    }

    public function assignedSalon(): BelongsTo
    {
        return $this->belongsTo(Salon::class, 'salon_id');
    }

    public function currentSalon(): ?Salon
    {
        if ($this->isSuperAdmin()) {
            return $this->active_salon_id ? $this->activeSalon : null;
        }

        if ($this->isKasir()) {
            return $this->assignedSalon;
        }

        $salon = $this->activeSalon;

        if ($salon && $salon->owner_id === $this->id) {
            return $salon;
        }

        return $this->ownedSalons()->orderBy('id')->first();
    }

    public function accessibleSalons(): Collection
    {
        if ($this->isSuperAdmin()) {
            return Salon::query()->orderBy('name')->get();
        }

        if ($this->isKasir()) {
            $salon = $this->assignedSalon;

            return $salon ? new Collection([$salon]) : new Collection;
        }

        return $this->ownedSalons()->orderBy('name')->get();
    }

    public function hasActiveSubscription(): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $current = $this->currentSalon();
        if ($current) {
            return $current->hasActiveSubscription();
        }

        return $this->subscription_ends_at?->isFuture() ?? false;
    }

    public function toFrontendArray(): array
    {
        $salon = $this->currentSalon();
        $salons = $this->isSuperAdmin()
            ? []
            : $this->accessibleSalons()->map(fn (Salon $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'salon_name' => $item->name,
                'phone' => $item->phone,
                'address' => $item->address,
                'logo_url' => $item->logoUrl(),
                'is_active' => $item->is_active,
                'receipt_footer_title' => $item->receipt_footer_title,
                'receipt_footer_message' => $item->receipt_footer_message,
                'subscription_started_at' => $item->subscription_started_at?->toIso8601String(),
                'subscription_ends_at' => $item->subscription_ends_at?->toIso8601String(),
            ])->values()->all();

        return array_merge($this->toArray(), [
            'role' => $this->isSuperAdmin() ? 'super_admin' : ($this->isKasir() ? 'kasir' : 'owner'),
            'active_salon_id' => $salon?->id,
            'salon_name' => $salon?->name ?? $this->salon_name,
            'salon_logo_url' => $salon?->logoUrl(),
            'phone' => $salon?->phone ?? $this->phone,
            'address' => $salon?->address ?? $this->address,
            'receipt_footer_title' => $salon?->receipt_footer_title ?? $this->receipt_footer_title,
            'receipt_footer_message' => $salon?->receipt_footer_message ?? $this->receipt_footer_message,
            'subscription_started_at' => ($salon?->subscription_started_at ?? $this->subscription_started_at)?->toIso8601String(),
            'subscription_ends_at' => ($salon?->subscription_ends_at ?? $this->subscription_ends_at)?->toIso8601String(),
            'active_salon' => $salon ? [
                'id' => $salon->id,
                'name' => $salon->name,
                'salon_name' => $salon->name,
                'phone' => $salon->phone,
                'address' => $salon->address,
                'logo_url' => $salon->logoUrl(),
                'is_active' => $salon->is_active,
                'receipt_footer_title' => $salon->receipt_footer_title,
                'receipt_footer_message' => $salon->receipt_footer_message,
                'subscription_started_at' => $salon->subscription_started_at?->toIso8601String(),
                'subscription_ends_at' => $salon->subscription_ends_at?->toIso8601String(),
            ] : null,
            'salons' => $salons,
        ]);
    }

    public function pelayananSalons(): HasMany
    {
        return $this->hasMany(PelayananSalon::class);
    }
}
