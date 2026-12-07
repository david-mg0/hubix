<?php

namespace App\Http\Controllers\Api\V1\Cuentas;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cuentas\BajaUsuarioRequest;
use App\Http\Requests\Cuentas\ConversionPedirRequest;
use App\Http\Requests\Cuentas\ExtraUsuarioRequest;
use App\Services\Cuentas\ConversionService;
use App\Services\Cuentas\EmpresaUsuariosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmpresaController extends Controller
{
    public function __construct(
        private readonly EmpresaUsuariosService $empresaUsuarios,
        private readonly ConversionService $conversion,
    ) {}

    public function listarExtras(Request $request): JsonResponse
    {
        return response()->json($this->empresaUsuarios->listarUsuariosEmpresa($request->user()));
    }

    public function crearExtra(ExtraUsuarioRequest $request): JsonResponse
    {
        return response()->json(
            $this->empresaUsuarios->altaExtra($request->user(), $request->validated()),
            201,
        );
    }

    public function bajaExtra(string $usuario_id, BajaUsuarioRequest $request): JsonResponse
    {
        return response()->json(
            $this->empresaUsuarios->bajaUsuarioExtra($request->user(), $usuario_id, $request->validated())
        );
    }

    public function consultarEstadoConversion(Request $request): JsonResponse
    {
        return response()->json($this->conversion->estadoPedidoConversion($request->user()));
    }

    public function pedirCambioTipo(ConversionPedirRequest $request): JsonResponse
    {
        return response()->json(
            $this->conversion->pedirConversion($request->user(), $request->validated()),
            201,
        );
    }
}
