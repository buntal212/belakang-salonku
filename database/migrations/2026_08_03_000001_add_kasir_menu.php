<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('menus')->updateOrInsert(
            ['route' => '/kasir'],
            [
                'label' => 'Kasir',
                'icon' => 'point_of_sale',
                'urut' => 4,
                'flaging' => '1',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table('menus')->where('route', '/kasir')->delete();
    }
};
