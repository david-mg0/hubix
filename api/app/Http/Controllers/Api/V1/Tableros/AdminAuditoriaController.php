<?php

namespace App\Http\Controllers\Api\V1\Tableros;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tableros\ListarAuditoriaRequest;
use App\Services\Tableros\AuditoriaConsultaService;
use Illuminate\Http\JsonResponse;

class AdminAuditoriaController extends Controller
{
    public function __construct(
        private readonly AuditoriaConsultaService $auditoria,
    ) {}

    public function index(ListarAuditoriaRequest $request): JsonResponse
    {
        $datos = $request->validated();

        return response()->json($this->auditoria->listarAuditoria(
            accion: $datos['accion'] ?? null,
            entidad: $datos['entidad'] ?? null,
            limite: (int) ($datos['limite'] ?? 200),
            desde: (int) ($datos['desde'] ?? 0),
        ));
    }
}
