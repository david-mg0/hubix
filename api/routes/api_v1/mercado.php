<?php

use App\Http\Controllers\Api\V1\Mercado\EquiposController;
use App\Http\Controllers\Api\V1\Mercado\ProveedorMercadoController;
use App\Http\Controllers\Api\V1\Mercado\SolicitudesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'usuario.activo', 'perfil.no_bloqueado'])->group(function () {
    // Equipos
    Route::prefix('equipos')->group(function () {
        Route::get('/', [EquiposController::class, 'index']);
        Route::post('/', [EquiposController::class, 'store']);
        Route::get('/{equipo_id}', [EquiposController::class, 'show'])->whereUuid('equipo_id');
        Route::delete('/{equipo_id}', [EquiposController::class, 'destroy'])->whereUuid('equipo_id');
    });

    // Solicitudes (ruta literal /vencer antes de rutas paramétricas)
    Route::prefix('solicitudes')->group(function () {
        Route::post('/', [SolicitudesController::class, 'store']);
        Route::get('/', [SolicitudesController::class, 'index']);
        Route::post('/vencer', [SolicitudesController::class, 'vencer']);

        Route::post('/{solicitud_id}/cancelar', [SolicitudesController::class, 'cancelar'])->whereUuid('solicitud_id');
        Route::post('/{solicitud_id}/aceptar', [SolicitudesController::class, 'aceptar'])->whereUuid('solicitud_id');
        Route::post('/{solicitud_id}/denegar', [SolicitudesController::class, 'denegar'])->whereUuid('solicitud_id');
        Route::post('/{solicitud_id}/cotizar', [SolicitudesController::class, 'cotizar'])->whereUuid('solicitud_id');
        Route::get('/{solicitud_id}/cotizaciones', [SolicitudesController::class, 'cotizaciones'])->whereUuid('solicitud_id');
    });

    // Mercado del proveedor, participaciones, cotizaciones e historial
    Route::get('/proveedor/solicitudes', [ProveedorMercadoController::class, 'solicitudes']);
    Route::get('/proveedor/por-cotizar', [ProveedorMercadoController::class, 'porCotizar']);

    Route::post('/participaciones/{participacion_id}/retirar', [ProveedorMercadoController::class, 'retirar'])->whereUuid('participacion_id');
    Route::post('/cotizaciones/{cotizacion_id}/elegir', [ProveedorMercadoController::class, 'elegir'])->whereUuid('cotizacion_id');
    Route::post('/cotizaciones/{cotizacion_id}/rechazar', [ProveedorMercadoController::class, 'rechazar'])->whereUuid('cotizacion_id');

    Route::get('/historial', [ProveedorMercadoController::class, 'historial']);
    Route::get('/clientes/{perfil_cliente_id}/historial', [ProveedorMercadoController::class, 'historialCliente'])->whereUuid('perfil_cliente_id');
});
