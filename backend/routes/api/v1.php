<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Middleware\EnsureGuestSession;
use Illuminate\Support\Facades\Route;

// Version 1 routes: "/api/v1" prefix, "api.v1." names.

Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function (): void {
    Route::middleware(EnsureGuestSession::class)->group(function (): void {
        Route::post('register', 'register')->middleware('throttle:register')->name('register');
        Route::post('login', 'login')->middleware('throttle:login')->name('login');
    });

    Route::post('logout', 'logout')->middleware('auth:web')->name('logout');
    Route::get('me', 'me')->middleware('auth:sanctum')->name('me');
});
