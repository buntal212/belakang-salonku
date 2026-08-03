<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Menu extends Model
{
    protected $table = 'menus';

    protected $fillable = [
        'label',
        'icon',
        'route',
        'urut',
        'flaging',
    ];

    protected function casts(): array
    {
        return [
            'urut' => 'integer',
        ];
    }
}
