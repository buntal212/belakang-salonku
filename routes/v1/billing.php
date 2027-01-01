<?php

use App\Http\Controllers\Api\V1\Billing\BillingController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/overview', [BillingController::class, 'overview'])->name('overview');
    Route::post('/preview', [BillingController::class, 'preview'])->name('preview');
    Route::post('/checkout', [BillingController::class, 'checkout'])->name('checkout');
    Route::get('/invoices/{invoiceNumber}', [BillingController::class, 'invoiceStatus'])
        ->where('invoiceNumber', '[A-Za-z0-9-]+')
        ->name('invoice-status');
});
