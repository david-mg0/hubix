<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'usuario.activo', 'perfil.no_bloqueado'])->group(function () {
        Route::get('/yo', [AuthController::class, 'yo']);
    });
});
