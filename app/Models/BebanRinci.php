<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'beban_header_id',
    'nama_beban',
    'qty',
    'nominal',
    'subtotal',
    'catatan',
])]
class BebanRinci extends Model
{
    protected $table = 'beban_rincis';

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'nominal' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    public function header(): BelongsTo
    {
        return $this->belongsTo(BebanHeader::class, 'beban_header_id');
    }
}
