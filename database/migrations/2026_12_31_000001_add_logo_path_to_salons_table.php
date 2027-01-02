<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('salons')) {
            return;
        }

        if (! Schema::hasColumn('salons', 'logo_path')) {
            Schema::table('salons', function (Blueprint $table) {
                $table->string('logo_path')->nullable()->after('address');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('salons') || ! Schema::hasColumn('salons', 'logo_path')) {
            return;
        }

        // Cegah penghapusan kolom jika sudah ada data logo tersimpan.
        if (DB::table('salons')->whereNotNull('logo_path')->exists()) {
            return;
        }

        Schema::table('salons', function (Blueprint $table) {
            $table->dropColumn('logo_path');
        });
    }
};
