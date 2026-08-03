<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('invoice_number')->unique();
            $table->string('customer_name')->nullable();
            $table->string('payment_method', 20);
            $table->decimal('subtotal', 15, 2);
            $table->decimal('total', 15, 2);
            $table->decimal('amount_paid', 15, 2);
            $table->decimal('change_amount', 15, 2)->default(0);
            $table->timestamp('paid_at');
            $table->timestamps();
            $table->index(['user_id', 'paid_at']);
        });

        Schema::create('cashier_payment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cashier_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pelayanan_salon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('service_name');
            $table->decimal('price', 15, 2);
            $table->unsignedInteger('quantity');
            $table->decimal('subtotal', 15, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashier_payment_items');
        Schema::dropIfExists('cashier_payments');
    }
};
