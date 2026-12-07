<?php

use App\Http\Controllers\Api\V1\CatalogoGeo\AdminCatalogoGeoController;
use App\Http\Controllers\Api\V1\CatalogoGeo\ArchivosController;
use App\Http\Controllers\Api\V1\CatalogoGeo\MapaController;
use App\Http\Controllers\Api\V1\CatalogoGeo\ReportesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'usuario.activo', 'perfil.no_bloqueado'])->group(function () {
    Route::prefix('mapa')->group(function () {
        Route::get('/buscar', [MapaController::class, 'buscar']);
        Route::get('/reversa', [MapaController::class, 'reversa']);
    });

    Route::get('/sintomas', [ArchivosController::class, 'sintomas']);
    Route::post('/archivos', [ArchivosController::class, 'subirFoto']);

    Route::get('/reportes', [ReportesController::class, 'index']);

    Route::middleware('admin')->prefix('admin')->group(function () {
        Route::post('/archivos', [AdminCatalogoGeoController::class, 'subirArchivo']);
        Route::get('/mapa', [AdminCatalogoGeoController::class, 'mapa']);
        Route::get('/reportes', [AdminCatalogoGeoController::class, 'reportes']);
        Route::get('/tarifas', [AdminCatalogoGeoController::class, 'tarifas']);
        Route::patch('/tarifas/tramos', [AdminCatalogoGeoController::class, 'editarTramo']);
    });
});
