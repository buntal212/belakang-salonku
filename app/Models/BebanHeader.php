<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'salon_id',
    'user_id',
    'created_by',
    'nomor_beban',
    'tanggal',
    'keterangan',
    'metode_pembayaran',
    'total',
])]
class BebanHeader extends Model
{
    protected $table = 'beban_headers';

    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
            'total' => 'decimal:2',
        ];
    }

    public function salon(): BelongsTo
    {
        return $this->belongsTo(Salon::class, 'salon_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function rincis(): HasMany
    {
        return $this->hasMany(BebanRinci::class, 'beban_header_id');
    }
}
