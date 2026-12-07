<?php

namespace App\Http\Controllers\Api\V1\Tableros;

use App\Http\Controllers\Controller;
use App\Services\Compartido\PerfilesHelper;
use App\Services\Tableros\TableroProveedorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProveedorTableroController extends Controller
{
    public function __construct(
        private readonly TableroProveedorService $tableroProveedor,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $perfilId = PerfilesHelper::exigirLadoAdministrativo($usuario);

        return response()->json(
            $this->tableroProveedor->obtenerTableroProveedor($usuario, $perfilId)
        );
    }
}
