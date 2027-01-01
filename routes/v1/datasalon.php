<?php

use App\Http\Controllers\Api\V1\DataSalon\DataSalonController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'subscription.active'])->group(function () {
    Route::get('/datasalon', [DataSalonController::class, 'index'])->name('index');
    Route::patch('/{salon}/toggle-status', [DataSalonController::class, 'toggleStatus'])->name('toggle-status');
});
