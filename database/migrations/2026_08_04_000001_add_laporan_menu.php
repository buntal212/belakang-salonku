<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('menus')->updateOrInsert(
            ['route' => '/laporan'],
            [
                'label' => 'Laporan',
                'icon' => 'assessment',
                'urut' => 5,
                'flaging' => '1',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table('menus')->where('route', '/laporan')->delete();
    }
};
