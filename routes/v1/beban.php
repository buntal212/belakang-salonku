<?php

use App\Http\Controllers\Api\V1\Beban\BebanController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'subscription.active'])->group(function () {
    Route::get('/', [BebanController::class, 'index'])->name('index');
    Route::post('/', [BebanController::class, 'store'])->name('store');
    Route::put('/{beban}', [BebanController::class, 'update'])->name('update');
    Route::delete('/{beban}', [BebanController::class, 'destroy'])->name('destroy');
});
