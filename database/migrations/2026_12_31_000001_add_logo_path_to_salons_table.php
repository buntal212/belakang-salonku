<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('salons', 'logo_path')) {
            Schema::table('salons', function (Blueprint $table) {
                $table->string('logo_path')->nullable()->after('address');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('salons', 'logo_path')) {
            Schema::table('salons', function (Blueprint $table) {
                $table->dropColumn('logo_path');
            });
        }
    }
};
