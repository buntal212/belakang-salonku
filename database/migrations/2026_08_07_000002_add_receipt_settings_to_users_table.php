<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('receipt_footer_title', 100)->default('Terima kasih')->after('address');
            $table->string('receipt_footer_message')->default('Silakan datang kembali')->after('receipt_footer_title');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['receipt_footer_title', 'receipt_footer_message']);
        });
    }
};
