<?php

use App\Http\Controllers\Api\CaptchaController;
use App\Http\Controllers\Api\LoginController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\RegisterController;
use Illuminate\Support\Facades\Route;

Route::get('/captcha', CaptchaController::class);
Route::post('/register', RegisterController::class);
Route::post('/login', LoginController::class);
Route::get('/v1/salons/{salon}/logo', [ProfileController::class, 'showSalonLogo']);

Route::middleware(['auth:sanctum', 'subscription.active'])->group(function () {
    Route::get('/menus', [MenuController::class, 'index']);
    Route::get('/me', [ProfileController::class, 'show']);
    Route::put('/v1/settings/receipt', [ProfileController::class, 'updateReceiptSettings']);
    Route::post('/v1/settings/salon', [ProfileController::class, 'updateSalonIdentity']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [ProfileController::class, 'logout']);
});

Route::prefix('v1/datasalon')
    ->name('v1.datasalon.')
    ->group(base_path('routes/v1/datasalon.php'));

Route::prefix('v1/subscription')
    ->name('v1.subscription.')
    ->group(base_path('routes/v1/subscription.php'));

Route::prefix('v1/salons')
    ->name('v1.salons.')
    ->group(base_path('routes/v1/salons.php'));

Route::prefix('v1/staff')
    ->name('v1.staff.')
    ->group(base_path('routes/v1/staff.php'));

Route::prefix('v1/pelayanansalon')
    ->name('v1.pelayanansalon.')
    ->group(base_path('routes/v1/pelayanansalon.php'));

Route::prefix('v1/kasir')
    ->name('v1.kasir.')
    ->group(base_path('routes/v1/kasir.php'));

Route::prefix('v1/beban')
    ->name('v1.beban.')
    ->group(base_path('routes/v1/beban.php'));

Route::prefix('v1/billing')
    ->name('v1.billing.')
    ->group(base_path('routes/v1/billing.php'));
