<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pelayanan_salons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('kode', 50);
            $table->string('nama_pelayanan');
            $table->decimal('harga', 15, 2);
            $table->timestamps();

            $table->unique(['user_id', 'kode']);
            $table->index(['user_id', 'nama_pelayanan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pelayanan_salons');
    }
};
