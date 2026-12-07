<?php

namespace App\Http\Controllers\Api\V1\Cuentas;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cuentas\ConversionAutorizarRequest;
use App\Http\Requests\Cuentas\EditarCuentaRequest;
use App\Http\Requests\Cuentas\EditarPerfilProveedorRequest;
use App\Http\Requests\Cuentas\MarcaInRequest;
use App\Http\Requests\Cuentas\RegistroAdministradorRequest;
use App\Http\Requests\Cuentas\RegistroClienteRequest;
use App\Http\Requests\Cuentas\RegistroProveedorRequest;
use App\Http\Resources\Auth\UsuarioOutResource;
use App\Services\Compartido\AuditoriaService;
use App\Services\Cuentas\CoberturaProveedorService;
use App\Services\Cuentas\ConversionService;
use App\Services\Cuentas\RegistroService;
use App\Services\Cuentas\UsuariosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminCuentasController extends Controller
{
    public function __construct(
        private readonly RegistroService $registro,
        private readonly UsuariosService $usuarios,
        private readonly CoberturaProveedorService $cobertura,
        private readonly ConversionService $conversion,
        private readonly AuditoriaService $auditoria,
    ) {}

    public function altaCliente(RegistroClienteRequest $request): JsonResponse
    {
        $admin = $request->user();
        $usuario = $this->registro->registrarCliente($request->validated(), $admin);

        $this->auditoria->registrarEvento(
            $admin->id,
            'alta_cuenta',
            'usuario',
            $usuario->id,
            "alta cliente {$usuario->correo}",
        );

        return (new UsuarioOutResource($usuario))->response()->setStatusCode(201);
    }

    public function altaProveedor(RegistroProveedorRequest $request): JsonResponse
    {
        $admin = $request->user();
        $usuario = $this->registro->registrarProveedor($request->validated(), $admin);
        $tipoCuenta = $usuario->tipo_cuenta?->value ?? $usuario->tipo_cuenta;

        $this->auditoria->registrarEvento(
            $admin->id,
            'alta_cuenta',
            'usuario',
            $usuario->id,
            "alta {$tipoCuenta} {$usuario->correo}",
        );

        return (new UsuarioOutResource($usuario))->response()->setStatusCode(201);
    }

    public function altaEmpresa(RegistroProveedorRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $datos['tipo_cuenta'] = 'empresa';

        $admin = $request->user();
        $usuario = $this->registro->registrarProveedor($datos, $admin);
        $tipoCuenta = $usuario->tipo_cuenta?->value ?? $usuario->tipo_cuenta;

        $this->auditoria->registrarEvento(
            $admin->id,
            'alta_cuenta',
            'usuario',
            $usuario->id,
            "alta {$tipoCuenta} {$usuario->correo}",
        );

        return (new UsuarioOutResource($usuario))->response()->setStatusCode(201);
    }

    public function altaNegocio(RegistroProveedorRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $datos['tipo_cuenta'] = 'negocio';

        $admin = $request->user();
        $usuario = $this->registro->registrarProveedor($datos, $admin);
        $tipoCuenta = $usuario->tipo_cuenta?->value ?? $usuario->tipo_cuenta;

        $this->auditoria->registrarEvento(
            $admin->id,
            'alta_cuenta',
            'usuario',
            $usuario->id,
            "alta {$tipoCuenta} {$usuario->correo}",
        );

        return (new UsuarioOutResource($usuario))->response()->setStatusCode(201);
    }

    public function altaAdministrador(RegistroAdministradorRequest $request): JsonResponse
    {
        $admin = $request->user();
        $usuario = $this->registro->registrarAdministrador($request->validated(), $admin);

        $this->auditoria->registrarEvento(
            $admin->id,
            'alta_cuenta',
            'usuario',
            $usuario->id,
            "alta administrador {$usuario->correo}",
        );

        return (new UsuarioOutResource($usuario))->response()->setStatusCode(201);
    }

    public function consultarUsuarios(): JsonResponse
    {
        return response()->json($this->usuarios->listarUsuarios());
    }

    public function consultarUsuario(string $usuario_id): JsonResponse
    {
        return response()->json($this->usuarios->detalleUsuario($usuario_id));
    }

    public function actualizarCuenta(string $usuario_id, EditarCuentaRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $detalle = $this->usuarios->editarCuenta($usuario_id, $datos);

        $this->auditoria->registrarEvento(
            $request->user()->id,
            'edicion_cuenta',
            'usuario',
            $usuario_id,
            "edición {$datos['correo']}",
        );

        return response()->json($detalle);
    }

    public function altaMarca(string $usuario_id, MarcaInRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $detalle = $this->usuarios->registrarMarca($usuario_id, $datos);

        $this->auditoria->registrarEvento(
            $request->user()->id,
            'marca',
            'usuario',
            $usuario_id,
            "{$datos['tipo']}:{$datos['codigo']}",
        );

        return response()->json($detalle, 201);
    }

    public function desbloquearCuenta(string $usuario_id, Request $request): JsonResponse
    {
        $detalle = $this->usuarios->desbloquearPerfil($usuario_id);

        $this->auditoria->registrarEvento(
            $request->user()->id,
            'desbloqueo',
            'usuario',
            $usuario_id,
            'desbloqueo de perfil',
        );

        return response()->json($detalle);
    }

    public function procesarBaja(string $usuario_id, Request $request): JsonResponse
    {
        $detalle = $this->usuarios->procesarBajaPerfil($usuario_id);

        $this->auditoria->registrarEvento(
            $request->user()->id,
            'baja_procesada',
            'usuario',
            $usuario_id,
            'baja de perfil procesada',
        );

        return response()->json($detalle);
    }

    public function consultarPerfilProveedor(string $perfil_proveedor_id): JsonResponse
    {
        return response()->json($this->cobertura->leerCobertura($perfil_proveedor_id));
    }

    public function actualizarPerfilProveedor(string $perfil_proveedor_id, EditarPerfilProveedorRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $salida = $this->cobertura->editarPerfilProveedor($perfil_proveedor_id, $datos);

        $this->auditoria->registrarEvento(
            $request->user()->id,
            'edicion_perfil_proveedor',
            'perfil_proveedor',
            $perfil_proveedor_id,
            $datos['nombre_comercial'] ?? 'cobertura',
        );

        return response()->json($salida);
    }

    public function consultarConversiones(Request $request): JsonResponse
    {
        $pendientes = filter_var($request->query('pendientes', true), FILTER_VALIDATE_BOOLEAN);

        return response()->json($this->conversion->listarConversiones($pendientes));
    }

    public function autorizarConversion(string $perfil_id, ConversionAutorizarRequest $request): JsonResponse
    {
        return response()->json(
            $this->conversion->autorizarConversion($request->user(), $perfil_id, $request->validated())
        );
    }

    public function rechazarConversion(string $perfil_id, Request $request): JsonResponse
    {
        return response()->json(
            $this->conversion->rechazarConversion($request->user(), $perfil_id)
        );
    }
}
