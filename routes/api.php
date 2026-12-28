<?php

use App\Http\Controllers\Api\EntradaController;
use Illuminate\Support\Facades\Route;

Route::get('/entradas', [EntradaController::class, 'index']);
Route::get('/entradas/{id}', [EntradaController::class, 'show']);