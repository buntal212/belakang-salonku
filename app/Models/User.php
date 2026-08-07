<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'username',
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

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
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

    public function hasActiveSubscription(): bool
    {
        return $this->subscription_ends_at?->isFuture() ?? false;
    }

    public function pelayananSalons(): HasMany
    {
        return $this->hasMany(PelayananSalon::class);
    }
}
