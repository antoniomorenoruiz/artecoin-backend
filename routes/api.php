<?php

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AdminMediaController;
use App\Http\Controllers\Api\AdminPostController;
use App\Http\Controllers\Api\ContactoController;
use App\Http\Controllers\Api\EntradaController;
use App\Http\Controllers\Api\EtiquetasCatalogoController;
use App\Http\Controllers\Api\ServicioProyectosController;
use Illuminate\Support\Facades\Route;

Route::get('/contacto/config', [ContactoController::class, 'config']);
Route::post('/contacto', [ContactoController::class, 'store'])->middleware(['throttle:contacto', 'contacto.origin']);

Route::get('/etiquetas/catalogo', [EtiquetasCatalogoController::class, 'show']);

Route::get('/entradas', [EntradaController::class, 'index']);
Route::get('/entradas/{id}', [EntradaController::class, 'show']);
Route::get('/servicios/{slug}/proyectos', [ServicioProyectosController::class, 'index']);

Route::prefix('admin')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout']);
        Route::get('/me', [AdminAuthController::class, 'me']);

        Route::get('/dashboard', [AdminDashboardController::class, 'summary']);
        Route::get('/posts/summary', [AdminDashboardController::class, 'summary']);
        Route::get('/posts', [AdminPostController::class, 'index']);
        Route::post('/media', [AdminMediaController::class, 'store']);
        Route::post('/posts', [AdminPostController::class, 'store']);
        Route::get('/posts/{id}', [AdminPostController::class, 'show']);
        Route::put('/posts/{id}', [AdminPostController::class, 'update']);
        Route::patch('/posts/{id}', [AdminPostController::class, 'update']);
        Route::delete('/posts/{id}', [AdminPostController::class, 'destroy']);
    });
});