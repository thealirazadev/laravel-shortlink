<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\LinkController;
use App\Http\Controllers\Api\StatsController;
use App\Http\Controllers\Api\TokenController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/tokens', [TokenController::class, 'index']);
    Route::post('/tokens', [TokenController::class, 'store']);
    Route::delete('/tokens', [TokenController::class, 'destroyOthers']);
    Route::delete('/tokens/{id}', [TokenController::class, 'destroy'])->whereNumber('id');
    Route::get('/links', [LinkController::class, 'index']);
    Route::post('/links', [LinkController::class, 'store'])->middleware('throttle:links');
    Route::get('/links/{id}', [LinkController::class, 'show']);
    Route::delete('/links/{id}', [LinkController::class, 'destroy']);
    Route::get('/links/{id}/stats', [StatsController::class, 'show']);
});
