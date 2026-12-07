<?php

use App\Http\Controllers\Api\V1\Tableros\AdminAuditoriaController;
use App\Http\Controllers\Api\V1\Tableros\AdminIngresosController;
use App\Http\Controllers\Api\V1\Tableros\AdminTableroController;
use App\Http\Controllers\Api\V1\Tableros\ProveedorTableroController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'usuario.activo', 'perfil.no_bloqueado'])->group(function () {
    Route::get('/proveedor/tablero', [ProveedorTableroController::class, 'show']);

    Route::prefix('admin')
        ->middleware(['admin'])
        ->group(function () {
            Route::get('/tablero', [AdminTableroController::class, 'show']);
            Route::get('/ingresos', [AdminIngresosController::class, 'show']);
            Route::get('/auditoria', [AdminAuditoriaController::class, 'index']);
        });
});
