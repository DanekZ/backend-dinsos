<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Public\PublicController;
use Illuminate\Support\Facades\Route;

Route::prefix('public')->middleware('throttle:60,1')->group(function () {
    Route::get('/dashboard', [PublicController::class, 'dashboard']);
    Route::get('/penerima', [PublicController::class, 'penerima']);
});

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    Route::get('/me', [AuthController::class, 'me'])->middleware('auth:sanctum');
});
