<?php

use App\Http\Controllers\Api\V1\Admin;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserRoleController;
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

Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');

// Admins only. Permissions are checked in the policies.
Route::prefix('admin')->name('admin.')->middleware('auth:sanctum')->group(function (): void {
    Route::controller(Admin\CategoryController::class)
        ->prefix('categories')->name('categories.')->whereNumber('category')
        ->group(function (): void {
            Route::post('/', 'store')->name('store');
            Route::patch('{category}', 'update')->name('update');
            Route::delete('{category}', 'destroy')->name('destroy');
        });
});

// Admins only. Permissions are checked in UserPolicy.
Route::prefix('users')->name('users.')->middleware('auth:sanctum')->group(function (): void {
    Route::get('/', [UserController::class, 'index'])->name('index');

    Route::controller(UserRoleController::class)->whereNumber('user')->group(function (): void {
        Route::put('{user}/roles/{role}', 'update')->name('roles.update');
        Route::delete('{user}/roles/{role}', 'destroy')->name('roles.destroy');
    });
});
