<?php

use App\Http\Controllers\Api\AuthTokenController;
use App\Http\Controllers\Api\RegionController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthTokenController::class, 'register']);
    Route::post('/login', [AuthTokenController::class, 'login']);

    Route::middleware(['auth:sanctum', 'user.active'])->group(function () {
        Route::get('/me', [AuthTokenController::class, 'me']);
        Route::post('/logout', [AuthTokenController::class, 'logout']);
    });
});

Route::prefix('regions')->group(function () {
    Route::get('/provinces', [RegionController::class, 'provinces']);
    Route::get('/cities/{province}', [RegionController::class, 'cities']);
    Route::get('/districts/{city}', [RegionController::class, 'districts']);
});
