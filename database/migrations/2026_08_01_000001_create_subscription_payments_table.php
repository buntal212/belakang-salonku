<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedInteger('duration_days')->default(30);
            $table->decimal('amount', 15, 2)->nullable();
            $table->timestamp('paid_at');
            $table->timestamp('confirmed_at');
            $table->foreignId('confirmed_by')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('reference')->nullable()->unique();
            $table->text('notes')->nullable();
            $table->timestamp('previous_ends_at')->nullable();
            $table->timestamp('new_ends_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
    }
};
