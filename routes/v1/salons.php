<?php

use App\Http\Controllers\Api\V1\Salons\SalonBranchController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'subscription.active'])->group(function () {
    Route::get('/', [SalonBranchController::class, 'index'])->name('index');
    Route::post('/', [SalonBranchController::class, 'store'])->name('store');
    Route::post('/clear-active', [SalonBranchController::class, 'clearActive'])->name('clear-active');
    Route::put('/{salon}', [SalonBranchController::class, 'update'])->name('update');
    Route::post('/{salon}/switch', [SalonBranchController::class, 'switchBranch'])->name('switch');
});
