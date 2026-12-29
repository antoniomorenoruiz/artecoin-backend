<?php

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AdminPostController;
use App\Http\Controllers\Api\EntradaController;
use Illuminate\Support\Facades\Route;

Route::get('/entradas', [EntradaController::class, 'index']);
Route::get('/entradas/{id}', [EntradaController::class, 'show']);

Route::prefix('admin')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout']);
        Route::get('/me', [AdminAuthController::class, 'me']);

        Route::get('/dashboard', [AdminDashboardController::class, 'summary']);
        Route::get('/posts/summary', [AdminDashboardController::class, 'summary']);
        Route::get('/posts', [AdminPostController::class, 'index']);
        Route::post('/posts', [AdminPostController::class, 'store']);
        Route::get('/posts/{id}', [AdminPostController::class, 'show']);
        Route::put('/posts/{id}', [AdminPostController::class, 'update']);
        Route::patch('/posts/{id}', [AdminPostController::class, 'update']);
        Route::delete('/posts/{id}', [AdminPostController::class, 'destroy']);
    });
});