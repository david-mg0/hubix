<?php

namespace App\Http\Controllers\Api\V1\Mercado;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mercado\EquipoStoreRequest;
use App\Http\Resources\Mercado\EquipoDetalleOutResource;
use App\Http\Resources\Mercado\EquipoOutResource;
use App\Services\Mercado\EquiposService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class EquiposController extends Controller
{
    public function __construct(
        private readonly EquiposService $equipos,
    ) {}

    public function index(Request $request)
    {
        $soloActivos = filter_var($request->query('solo_activos', false), FILTER_VALIDATE_BOOLEAN);
        $lista = $this->equipos->listarEquipos($request->user(), $soloActivos);

        return EquipoOutResource::collection($lista);
    }

    public function show(Request $request, string $equipo_id): EquipoDetalleOutResource
    {
        $detalle = $this->equipos->detalleEquipo($request->user(), $equipo_id);

        return new EquipoDetalleOutResource($detalle);
    }

    public function store(EquipoStoreRequest $request): JsonResponse
    {
        $equipo = $this->equipos->crearEquipo($request->user(), $request->validated());

        return (new EquipoOutResource($equipo))
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(Request $request, string $equipo_id): Response
    {
        $this->equipos->borrarEquipo($request->user(), $equipo_id);

        return response()->noContent();
    }
}
