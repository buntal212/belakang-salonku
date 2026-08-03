<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('menus')->updateOrInsert(
            ['route' => '/pelayanan-salon'],
            [
                'label' => 'Pelayanan Salon',
                'icon' => 'content_cut',
                'urut' => 3,
                'flaging' => '1',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table('menus')->where('route', '/pelayanan-salon')->delete();
    }
};
