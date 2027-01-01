<?php

use App\Http\Controllers\Api\V1\Subscription\SubscriptionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'subscription.active'])
    ->post('/{salon}', [SubscriptionController::class, 'store'])
    ->name('store');
