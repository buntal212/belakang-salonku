<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('username');
        $table->string('name');
        $table->string('salon_name')->nullable();
        $table->string('email');
        $table->timestamp('subscription_ends_at')->nullable();
        $table->timestamps();
    });
    Schema::create('pelayanan_salons', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->string('nama_pelayanan');
        $table->decimal('harga', 15, 2);
        $table->timestamps();
    });
    Schema::create('cashier_payments', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('created_by');
        $table->string('invoice_number')->unique();
        $table->string('customer_name')->nullable();
        $table->string('payment_method');
        $table->decimal('subtotal', 15, 2);
        $table->decimal('total', 15, 2);
        $table->decimal('amount_paid', 15, 2);
        $table->decimal('change_amount', 15, 2);
        $table->timestamp('paid_at');
        $table->timestamps();
    });
    Schema::create('cashier_payment_items', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('cashier_payment_id');
        $table->unsignedBigInteger('pelayanan_salon_id')->nullable();
        $table->string('service_name');
        $table->decimal('price', 15, 2);
        $table->unsignedInteger('quantity');
        $table->decimal('subtotal', 15, 2);
        $table->timestamps();
    });

    DB::table('users')->insert([
        'id' => 1, 'username' => 'salon-satu', 'name' => 'Owner Salon',
        'salon_name' => 'Salon Satu', 'email' => 'salon@example.com',
        'subscription_ends_at' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('pelayanan_salons')->insert([
        'id' => 10, 'user_id' => 1, 'nama_pelayanan' => 'CAT RAMBUT', 'harga' => 75000,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    Sanctum::actingAs(User::findOrFail(1));
});

afterEach(function () {
    Schema::dropIfExists('cashier_payment_items');
    Schema::dropIfExists('cashier_payments');
    Schema::dropIfExists('pelayanan_salons');
    Schema::dropIfExists('users');
});

test('kasir menyimpan pembayaran dan menghitung total serta kembalian di server', function () {
    $this->postJson('/api/v1/kasir', [
        'customer_name' => 'BUDI',
        'payment_method' => 'cash',
        'amount_paid' => 200000,
        'items' => [['service_id' => 10, 'quantity' => 2]],
    ])->assertCreated()
        ->assertJsonPath('data.payment.total', '150000.00')
        ->assertJsonPath('data.payment.change_amount', '50000.00')
        ->assertJsonPath('data.payment.items.0.service_name', 'CAT RAMBUT');

    $this->assertDatabaseHas('cashier_payments', ['user_id' => 1, 'total' => 150000]);
    $this->assertDatabaseHas('cashier_payment_items', ['quantity' => 2, 'subtotal' => 150000]);
    $this->getJson('/api/v1/kasir')
        ->assertOk()
        ->assertJsonCount(1, 'data.payments')
        ->assertJsonPath('data.payments.0.items.0.service_name', 'CAT RAMBUT')
        ->assertJsonPath('data.payments.0.items.0.quantity', 2)
        ->assertJsonPath('data.payments.0.items.0.subtotal', 150000);
});

test('kasir menolak pembayaran tunai yang kurang', function () {
    $this->postJson('/api/v1/kasir', [
        'payment_method' => 'cash',
        'amount_paid' => 50000,
        'items' => [['service_id' => 10, 'quantity' => 1]],
    ])->assertUnprocessable()->assertJsonValidationErrors('amount_paid');
});
