<?php

use App\Http\Controllers\Api\V1\Kasir\KasirController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'subscription.active'])->group(function () {
    Route::get('/', [KasirController::class, 'index'])->name('index');
    Route::post('/', [KasirController::class, 'store'])->name('store');
});
