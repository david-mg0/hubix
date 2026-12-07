<?php

use App\Http\Controllers\Api\V1\Cuentas\AdminCuentasController;
use App\Http\Controllers\Api\V1\Cuentas\AuthCuentasController;
use App\Http\Controllers\Api\V1\Cuentas\EmpresaController;
use App\Http\Controllers\Api\V1\Cuentas\ProveedorPerfilController;
use Illuminate\Support\Facades\Route;

// Auth (recuperación y solicitud de baja; login y yo están en auth.php)
Route::prefix('auth')->group(function () {
    Route::post('/recuperar', [AuthCuentasController::class, 'recuperar']);
    Route::post('/recuperar/confirmar', [AuthCuentasController::class, 'recuperarConfirmar']);

    Route::middleware(['auth:sanctum', 'usuario.activo', 'perfil.no_bloqueado'])->group(function () {
        Route::post('/baja', [AuthCuentasController::class, 'baja']);
    });
});

// Empresa (cuentas extra y solicitud de conversión)
Route::prefix('empresa')
    ->middleware(['auth:sanctum', 'usuario.activo', 'perfil.no_bloqueado'])
    ->group(function () {
        Route::get('/usuarios', [EmpresaController::class, 'listarExtras']);
        Route::post('/usuarios', [EmpresaController::class, 'crearExtra']);
        Route::post('/usuarios/{usuario_id}/baja', [EmpresaController::class, 'bajaExtra'])->whereUuid('usuario_id');
        Route::get('/conversion/estado', [EmpresaController::class, 'consultarEstadoConversion']);
        Route::post('/conversion', [EmpresaController::class, 'pedirCambioTipo']);
    });

// Proveedor (perfil propio y categorías)
Route::prefix('proveedor')
    ->middleware(['auth:sanctum', 'usuario.activo', 'perfil.no_bloqueado'])
    ->group(function () {
        Route::get('/categorias', [ProveedorPerfilController::class, 'listarCategoriasPropias']);
        Route::get('/perfil', [ProveedorPerfilController::class, 'obtenerPerfilPropio']);
        Route::patch('/perfil', [ProveedorPerfilController::class, 'editarPerfilPropio']);
    });

// Admin (cuentas, perfiles proveedor, marcas, desbloqueo, baja y conversiones)
Route::prefix('admin')
    ->middleware(['auth:sanctum', 'usuario.activo', 'perfil.no_bloqueado', 'admin'])
    ->group(function () {
        Route::post('/clientes', [AdminCuentasController::class, 'altaCliente']);
        Route::post('/proveedores', [AdminCuentasController::class, 'altaProveedor']);
        Route::post('/empresas', [AdminCuentasController::class, 'altaEmpresa']);
        Route::post('/negocios', [AdminCuentasController::class, 'altaNegocio']);
        Route::post('/administradores', [AdminCuentasController::class, 'altaAdministrador']);

        Route::get('/usuarios', [AdminCuentasController::class, 'consultarUsuarios']);
        Route::get('/usuarios/{usuario_id}', [AdminCuentasController::class, 'consultarUsuario'])->whereUuid('usuario_id');
        Route::patch('/usuarios/{usuario_id}', [AdminCuentasController::class, 'actualizarCuenta'])->whereUuid('usuario_id');
        Route::post('/usuarios/{usuario_id}/marcas', [AdminCuentasController::class, 'altaMarca'])->whereUuid('usuario_id');
        Route::post('/usuarios/{usuario_id}/desbloqueo', [AdminCuentasController::class, 'desbloquearCuenta'])->whereUuid('usuario_id');
        Route::post('/usuarios/{usuario_id}/baja', [AdminCuentasController::class, 'procesarBaja'])->whereUuid('usuario_id');

        Route::get('/perfiles-proveedor/{perfil_proveedor_id}', [AdminCuentasController::class, 'consultarPerfilProveedor'])->whereUuid('perfil_proveedor_id');
        Route::patch('/perfiles-proveedor/{perfil_proveedor_id}', [AdminCuentasController::class, 'actualizarPerfilProveedor'])->whereUuid('perfil_proveedor_id');

        Route::get('/conversiones', [AdminCuentasController::class, 'consultarConversiones']);
        Route::post('/conversiones/{perfil_id}/autorizar', [AdminCuentasController::class, 'autorizarConversion'])->whereUuid('perfil_id');
        Route::post('/conversiones/{perfil_id}/rechazar', [AdminCuentasController::class, 'rechazarConversion'])->whereUuid('perfil_id');
    });
