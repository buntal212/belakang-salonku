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
        $table->timestamp('subscription_ends_at')->nullable();
        $table->timestamps();
    });

    Schema::create('pelayanan_salons', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->string('kode', 50)->nullable();
        $table->string('nama_pelayanan');
        $table->decimal('harga', 15, 2);
        $table->timestamps();
    });

    DB::table('users')->insert([
        'id' => 1,
        'username' => 'salon-satu',
        'name' => 'Owner Salon Satu',
        'salon_name' => 'Salon Satu',
        'email' => 'salon@example.com',
        'subscription_ends_at' => now()->addMonth(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Sanctum::actingAs(User::findOrFail(1));
});

afterEach(function () {
    Schema::dropIfExists('pelayanan_salons');
    Schema::dropIfExists('users');
});

test('pelayanan disimpan menggunakan id tanpa kode', function () {
    $payload = [
        'nama_pelayanan' => 'CAT RAMBUT',
        'harga' => 50000,
    ];

    $this->postJson('/api/v1/pelayanansalon', $payload)
        ->assertCreated()
        ->assertJsonPath('data.pelayanan.id', 1);

    $this->assertDatabaseHas('pelayanan_salons', [
        'user_id' => 1,
        'nama_pelayanan' => 'CAT RAMBUT',
    ]);

    $this->postJson('/api/v1/pelayanansalon', $payload)
        ->assertCreated()
        ->assertJsonPath('data.pelayanan.id', 2);
});

test('super admin dapat memfilter pelayanan berdasarkan salon', function () {
    DB::table('users')->insert([
        [
            'id' => 2,
            'username' => 'salon-dua',
            'name' => 'Owner Salon Dua',
            'salon_name' => 'Salon Dua',
            'email' => 'salon2@example.com',
            'subscription_ends_at' => now()->addMonth(),
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'id' => 99,
            'username' => 'sa',
            'name' => 'Super Admin',
            'salon_name' => null,
            'email' => 'sa@example.com',
            'subscription_ends_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    DB::table('pelayanan_salons')->insert([
        [
            'user_id' => 1,
            'nama_pelayanan' => 'CAT RAMBUT',
            'harga' => 50000,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'user_id' => 2,
            'nama_pelayanan' => 'CREAMBATH',
            'harga' => 75000,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    Sanctum::actingAs(User::findOrFail(99));

    $this->getJson('/api/v1/pelayanansalon?salon_id=2')
        ->assertOk()
        ->assertJsonCount(1, 'data.pelayanan')
        ->assertJsonPath('data.pelayanan.0.nama_pelayanan', 'CREAMBATH')
        ->assertJsonPath('data.pelayanan.0.user.salon_name', 'Salon Dua');

    $this->postJson('/api/v1/pelayanansalon', [
        'salon_id' => 2,
        'nama_pelayanan' => 'HAIR SPA',
        'harga' => 100000,
    ])->assertCreated();

    $this->assertDatabaseHas('pelayanan_salons', [
        'user_id' => 2,
        'nama_pelayanan' => 'HAIR SPA',
    ]);
});
