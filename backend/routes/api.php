<?php

use App\Http\Controllers\Public\PublicController;
use Illuminate\Support\Facades\Route;

Route::prefix('public')->middleware('throttle:60,1')->group(function () {
    Route::get('/dashboard', [PublicController::class, 'dashboard']);
    Route::get('/penerima', [PublicController::class, 'penerima']);
});
