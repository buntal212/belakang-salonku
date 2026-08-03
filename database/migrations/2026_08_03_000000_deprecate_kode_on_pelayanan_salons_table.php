<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pelayanan_salons', 'kode')) {
            return;
        }

        Schema::table('pelayanan_salons', function (Blueprint $table) {
            $table->dropUnique('pelayanan_salons_user_id_kode_unique');
            $table->string('kode', 50)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('pelayanan_salons', 'kode')) {
            return;
        }

        Schema::table('pelayanan_salons', function (Blueprint $table) {
            $table->string('kode', 50)->nullable(false)->change();
            $table->unique(['user_id', 'kode']);
        });
    }
};
