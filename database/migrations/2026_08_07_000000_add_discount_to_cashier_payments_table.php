<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cashier_payments')) {
            return;
        }

        if (! Schema::hasColumn('cashier_payments', 'discount')) {
            Schema::table('cashier_payments', function (Blueprint $table) {
                $table->decimal('discount', 15, 2)->default(0)->after('subtotal');
            });

            return;
        }

        // Pastikan baris existing yang bernilai NULL tetap valid tanpa mempersempit skema.
        DB::table('cashier_payments')
            ->whereNull('discount')
            ->update(['discount' => 0]);
    }

    public function down(): void
    {
        // Sengaja tidak menghapus kolom discount agar tidak merusak data legacy yang sudah ada sebelum migration ini.
    }
};
