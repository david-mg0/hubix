<?php

namespace App\Http\Controllers\Api\V1\Cuentas;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cuentas\EditarPerfilProveedorRequest;
use App\Services\Compartido\PerfilesHelper;
use App\Services\Cuentas\CoberturaProveedorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProveedorPerfilController extends Controller
{
    public function __construct(
        private readonly CoberturaProveedorService $cobertura,
    ) {}

    public function listarCategoriasPropias(Request $request): JsonResponse
    {
        $perfilId = PerfilesHelper::exigirProveedor($request->user());

        return response()->json($this->cobertura->categoriasDelProveedor($perfilId));
    }

    public function obtenerPerfilPropio(Request $request): JsonResponse
    {
        $perfilId = PerfilesHelper::exigirProveedor($request->user());

        return response()->json($this->cobertura->leerCobertura($perfilId));
    }

    public function editarPerfilPropio(EditarPerfilProveedorRequest $request): JsonResponse
    {
        $perfilId = PerfilesHelper::exigirLadoAdministrativo($request->user());

        return response()->json($this->cobertura->editarPerfilProveedor($perfilId, $request->validated()));
    }
}
