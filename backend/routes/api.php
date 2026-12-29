<?php

use Illuminate\Support\Facades\Route;

// Each API version has its own file. Laravel adds the "/api" prefix.
Route::prefix('v1')
    ->name('api.v1.')
    ->group(base_path('routes/api/v1.php'));
