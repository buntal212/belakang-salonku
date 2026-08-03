<?php

use App\Http\Controllers\Api\V1\DataSalon\DataSalonController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'subscription.active'])
    ->get('/datasalon', [DataSalonController::class, 'index'])
    ->name('index');
