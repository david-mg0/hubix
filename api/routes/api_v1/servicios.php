<?php

use App\Http\Controllers\Api\V1\Servicios\AdminTrabajosController;
use App\Http\Controllers\Api\V1\Servicios\ServiciosController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'usuario.activo', 'perfil.no_bloqueado'])->group(function () {
    Route::prefix('servicios')->group(function () {
        Route::get('/{servicio_id}', [ServiciosController::class, 'show'])->whereUuid('servicio_id');
        Route::post('/{servicio_id}/tecnico', [ServiciosController::class, 'asignarTecnico'])->whereUuid('servicio_id');
        Route::post('/{servicio_id}/iniciar', [ServiciosController::class, 'iniciar'])->whereUuid('servicio_id');
        Route::post('/{servicio_id}/terminar', [ServiciosController::class, 'terminar'])->whereUuid('servicio_id');
        Route::post('/{servicio_id}/informe', [ServiciosController::class, 'informe'])->whereUuid('servicio_id');
        Route::post('/{servicio_id}/calificar', [ServiciosController::class, 'calificar'])->whereUuid('servicio_id');
        Route::post('/{servicio_id}/cancelar', [ServiciosController::class, 'cancelar'])->whereUuid('servicio_id');
        Route::post('/{servicio_id}/reclamaciones', [ServiciosController::class, 'abrirReclamacion'])->whereUuid('servicio_id');
    });
});

Route::prefix('admin')
    ->middleware(['auth:sanctum', 'usuario.activo', 'perfil.no_bloqueado', 'admin'])
    ->group(function () {
        Route::get('/trabajos', [AdminTrabajosController::class, 'index']);
        Route::get('/trabajos/{solicitud_id}', [AdminTrabajosController::class, 'show'])->whereUuid('solicitud_id');
        Route::post('/trabajos/{solicitud_id}/marcas', [AdminTrabajosController::class, 'registrarMarca'])->whereUuid('solicitud_id');
        Route::post('/trabajos/{solicitud_id}/reclamaciones/{reclamacion_id}/cerrar', [AdminTrabajosController::class, 'cerrarReclamacion'])
            ->whereUuid('solicitud_id')
            ->whereUuid('reclamacion_id');
    });
