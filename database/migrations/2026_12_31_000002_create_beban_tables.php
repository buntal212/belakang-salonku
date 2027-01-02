<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('beban_headers')) {
            Schema::create('beban_headers', function (Blueprint $table) {
                $table->id();
                // Cegah cascade delete pada histori keuangan beban saat salon/user dihapus.
                $table->foreignId('salon_id')->constrained('salons')->cascadeOnUpdate()->restrictOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
                $table->string('nomor_beban', 40)->unique();
                $table->date('tanggal');
                $table->string('keterangan')->nullable();
                $table->string('metode_pembayaran', 20)->default('cash');
                $table->decimal('total', 15, 2)->default(0);
                $table->timestamps();

                $table->index(['salon_id', 'tanggal']);
            });
        }

        if (! Schema::hasTable('beban_rincis')) {
            Schema::create('beban_rincis', function (Blueprint $table) {
                $table->id();
                $table->foreignId('beban_header_id')->constrained('beban_headers')->cascadeOnUpdate()->cascadeOnDelete();
                $table->string('nama_beban', 150);
                $table->unsignedInteger('qty')->default(1);
                $table->decimal('nominal', 15, 2)->default(0);
                $table->decimal('subtotal', 15, 2)->default(0);
                $table->string('catatan')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Cegah penghapusan histori transaksi beban saat rollback jika sudah berisi data.
        if (Schema::hasTable('beban_headers') && DB::table('beban_headers')->exists()) {
            return;
        }

        Schema::dropIfExists('beban_rincis');
        Schema::dropIfExists('beban_headers');
    }
};
