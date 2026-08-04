<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('menus')->updateOrInsert(
            ['route' => '/pengaturan'],
            [
                'label' => 'Pengaturan',
                'icon' => 'settings',
                'urut' => 6,
                'flaging' => '0',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table('menus')->where('route', '/pengaturan')->delete();
    }
};
