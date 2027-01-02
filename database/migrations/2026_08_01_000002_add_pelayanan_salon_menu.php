<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('menus')) {
            Schema::create('menus', function (Blueprint $table) {
                $table->id();
                $table->string('label');
                $table->string('icon')->nullable();
                $table->string('route')->unique();
                $table->integer('urut')->nullable();
                $table->string('flaging', 10)->default('1');
                $table->timestamps();
            });
        }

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
