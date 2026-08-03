<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('username')->nullable();
        $table->string('name');
        $table->string('salon_name')->nullable();
        $table->string('email');
        $table->string('phone')->nullable();
        $table->text('address')->nullable();
        $table->boolean('flaging')->default(true);
        $table->timestamp('subscription_started_at')->nullable();
        $table->timestamp('subscription_ends_at')->nullable();
        $table->timestamps();
    });

    Schema::create('subscription_payments', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedInteger('duration_days');
        $table->decimal('amount', 15, 2)->nullable();
        $table->timestamp('paid_at');
        $table->timestamp('confirmed_at');
        $table->unsignedBigInteger('confirmed_by');
        $table->string('reference')->nullable();
        $table->text('notes')->nullable();
        $table->timestamp('previous_ends_at')->nullable();
        $table->timestamp('new_ends_at');
        $table->timestamps();
    });

    DB::table('users')->insert([
        'username' => 'salon-satu',
        'name' => 'Owner Salon Satu',
        'salon_name' => 'Salon Satu',
        'email' => 'salon@example.com',
        'phone' => '08123456789',
        'address' => 'Jakarta',
        'flaging' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('users')->insert([
        'id' => 99,
        'username' => 'sa',
        'name' => 'Super Admin',
        'salon_name' => null,
        'email' => 'sa@example.com',
        'flaging' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

afterEach(function () {
    Schema::dropIfExists('subscription_payments');
    Schema::dropIfExists('users');
});

test('endpoint data salon membutuhkan autentikasi', function () {
    $this->getJson('/api/v1/datasalon/datasalon')->assertUnauthorized();
});

test('user biasa tidak boleh mengakses data salon', function () {
    Sanctum::actingAs(new User(['username' => 'user-biasa']));
    $this->getJson('/api/v1/datasalon/datasalon')->assertForbidden();
});

test('super admin dapat melihat data salon', function () {
    Sanctum::actingAs(new User(['username' => 'sa']));
    $this->getJson('/api/v1/datasalon/datasalon')
        ->assertOk()
        ->assertJsonCount(1, 'data.salons')
        ->assertJsonPath('data.salons.0.salon_name', 'Salon Satu')
        ->assertJsonPath('data.pagination.has_more_pages', false);
});

test('super admin dapat menambah masa aktif salon selama 30 hari', function () {
    Sanctum::actingAs(User::findOrFail(99));

    $response = $this->postJson('/api/v1/subscription/1');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.payment.duration_days', 30);

    expect(now()->diffInDays(User::find(1)->subscription_ends_at))->toBeGreaterThanOrEqual(29.9);
});
