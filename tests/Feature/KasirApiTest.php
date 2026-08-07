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
        $table->string('phone')->nullable();
        $table->text('address')->nullable();
        $table->string('receipt_footer_title')->default('Terima kasih');
        $table->string('receipt_footer_message')->default('Silakan datang kembali');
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
        $table->string('customer_phone', 20)->nullable();
        $table->string('payment_method');
        $table->decimal('subtotal', 15, 2);
        $table->decimal('discount', 15, 2)->default(0);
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
        'customer_phone' => '081234567890',
        'payment_method' => 'cash',
        'amount_paid' => 200000,
        'items' => [['service_id' => 10, 'quantity' => 2]],
    ])->assertCreated()
        ->assertJsonPath('data.payment.total', '150000.00')
        ->assertJsonPath('data.payment.customer_phone', '081234567890')
        ->assertJsonPath('data.payment.change_amount', '50000.00')
        ->assertJsonPath('data.payment.items.0.service_name', 'CAT RAMBUT');

    $this->assertDatabaseHas('cashier_payments', [
        'user_id' => 1,
        'customer_phone' => '081234567890',
        'total' => 150000,
    ]);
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

test('kasir menyimpan diskon rupiah dan menghitung total setelah diskon', function () {
    $this->postJson('/api/v1/kasir', [
        'payment_method' => 'cash',
        'discount' => 25000,
        'amount_paid' => 150000,
        'items' => [['service_id' => 10, 'quantity' => 2]],
    ])->assertCreated()
        ->assertJsonPath('data.payment.subtotal', '150000.00')
        ->assertJsonPath('data.payment.discount', '25000.00')
        ->assertJsonPath('data.payment.total', '125000.00')
        ->assertJsonPath('data.payment.change_amount', '25000.00');

    $this->assertDatabaseHas('cashier_payments', [
        'subtotal' => 150000,
        'discount' => 25000,
        'total' => 125000,
    ]);
});

test('kasir menolak diskon yang melebihi subtotal', function () {
    $this->postJson('/api/v1/kasir', [
        'payment_method' => 'cash',
        'discount' => 80000,
        'amount_paid' => 0,
        'items' => [['service_id' => 10, 'quantity' => 1]],
    ])->assertUnprocessable()->assertJsonValidationErrors('discount');
});

test('salon dapat mengubah pesan penutup struk tanpa menduplikasi identitas salon', function () {
    $this->putJson('/api/v1/settings/receipt', [
        'receipt_footer_title' => 'Cantik setiap hari',
        'receipt_footer_message' => 'Sampai jumpa kembali',
    ])->assertOk()
        ->assertJsonPath('data.user.salon_name', 'Salon Satu')
        ->assertJsonPath('data.user.receipt_footer_title', 'Cantik setiap hari')
        ->assertJsonPath('data.user.receipt_footer_message', 'Sampai jumpa kembali');

    $this->assertDatabaseHas('users', [
        'id' => 1,
        'salon_name' => 'Salon Satu',
        'receipt_footer_title' => 'Cantik setiap hari',
        'receipt_footer_message' => 'Sampai jumpa kembali',
    ]);
});
