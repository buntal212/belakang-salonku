<?php

use App\Http\Controllers\Api\V1\PelayananSalon\PelayananSalonController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'subscription.active'])->group(function () {
    Route::get('/', [PelayananSalonController::class, 'index'])->name('index');
    Route::post('/', [PelayananSalonController::class, 'store'])->name('store');
    Route::put('/{pelayananSalon}', [PelayananSalonController::class, 'update'])->name('update');
    Route::delete('/{pelayananSalon}', [PelayananSalonController::class, 'destroy'])->name('destroy');
});
