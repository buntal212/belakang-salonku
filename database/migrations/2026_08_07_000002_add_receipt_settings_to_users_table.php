<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'receipt_footer_title')) {
                // Selaras dengan server existing: varchar(255) nullable dengan default aman untuk instalasi baru.
                $table->string('receipt_footer_title', 255)->nullable()->default('Terima kasih')->after('address');
            }

            if (! Schema::hasColumn('users', 'receipt_footer_message')) {
                // Selaras dengan server existing: text nullable agar tidak mempersempit pesan footer panjang.
                $table->text('receipt_footer_message')->nullable()->after('receipt_footer_title');
            }
        });
    }

    public function down(): void
    {
        // Sengaja tidak menghapus kolom receipt_footer_* agar tidak merusak data legacy yang sudah ada sebelum migration ini.
    }
};
