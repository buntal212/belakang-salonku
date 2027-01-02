<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cashier_payments')) {
            return;
        }

        if (! Schema::hasColumn('cashier_payments', 'customer_phone')) {
            Schema::table('cashier_payments', function (Blueprint $table) {
                // Gunakan varchar(255) nullable agar selaras dengan skema server existing dan tidak pernah mempersempit data.
                $table->string('customer_phone', 255)->nullable()->after('customer_name');
            });
        }
    }

    public function down(): void
    {
        // Sengaja tidak menghapus kolom customer_phone agar tidak merusak data legacy yang sudah ada sebelum migration ini.
    }
};
