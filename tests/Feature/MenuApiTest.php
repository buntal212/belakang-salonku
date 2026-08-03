<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Schema::create('menus', function (Blueprint $table) {
        $table->increments('id');
        $table->string('label')->nullable();
        $table->string('icon')->nullable();
        $table->string('route')->nullable();
        $table->integer('urut')->nullable();
        $table->string('flaging', 1)->nullable();
        $table->timestamps();
    });

    DB::table('menus')->insert([
        [
            'label' => 'Profil',
            'icon' => 'person',
            'route' => '/profil',
            'urut' => 1,
            'flaging' => '1',
        ],
        [
            'label' => 'Data Salon',
            'icon' => 'storefront',
            'route' => '/data-salon',
            'urut' => 2,
            'flaging' => null,
        ],
        [
            'label' => 'Kasir',
            'icon' => 'point_of_sale',
            'route' => '/kasir',
            'urut' => 4,
            'flaging' => '1',
        ],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('menus');
});

test('menu membutuhkan autentikasi', function () {
    $this->getJson('/api/menus')
        ->assertUnauthorized();
});

test('user biasa hanya menerima menu dengan flaging satu', function () {
    Sanctum::actingAs(new User([
        'username' => 'user-biasa',
        'subscription_ends_at' => now()->addDay(),
    ]));

    $this->getJson('/api/menus')
        ->assertOk()
        ->assertJsonCount(2, 'data.menus')
        ->assertJsonPath('data.menus.0.label', 'Profil')
        ->assertJsonPath('data.menus.1.label', 'Kasir');
});

test('super admin sa menerima semua menu', function () {
    Sanctum::actingAs(new User(['username' => 'sa']));

    $this->getJson('/api/menus')
        ->assertOk()
        ->assertJsonCount(3, 'data.menus')
        ->assertJsonPath('data.menus.0.label', 'Profil')
        ->assertJsonPath('data.menus.1.label', 'Data Salon')
        ->assertJsonPath('data.menus.2.label', 'Kasir');
});
