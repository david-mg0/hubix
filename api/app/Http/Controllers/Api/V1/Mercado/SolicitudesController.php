<?php

namespace App\Http\Controllers\Api\V1\Mercado;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mercado\CotizacionStoreRequest;
use App\Http\Requests\Mercado\SolicitudStoreRequest;
use App\Http\Resources\Mercado\ParticipacionOutResource;
use App\Http\Resources\Mercado\SolicitudOutResource;
use App\Services\Mercado\CotizacionesService;
use App\Services\Mercado\SolicitudesService;
use App\Services\Mercado\VencimientosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SolicitudesController extends Controller
{
    public function __construct(
        private readonly SolicitudesService $solicitudes,
        private readonly CotizacionesService $cotizaciones,
        private readonly VencimientosService $vencimientos,
    ) {}

    public function store(SolicitudStoreRequest $request): JsonResponse
    {
        $solicitud = $this->solicitudes->publicar($request->user(), $request->validated());

        return (new SolicitudOutResource($solicitud))
            ->response()
            ->setStatusCode(201);
    }

    public function index(Request $request)
    {
        $lista = $this->solicitudes->listarPropias($request->user());

        return SolicitudOutResource::collection($lista);
    }

    public function vencer(): JsonResponse
    {
        return response()->json($this->vencimientos->ejecutarCiclo24h());
    }

    public function cancelar(Request $request, string $solicitud_id): SolicitudOutResource
    {
        $solicitud = $this->solicitudes->cancelar($request->user(), $solicitud_id);

        return new SolicitudOutResource($solicitud);
    }

    public function aceptar(Request $request, string $solicitud_id): JsonResponse
    {
        $participacion = $this->solicitudes->decidir($request->user(), $solicitud_id, true);

        return (new ParticipacionOutResource($participacion))
            ->response()
            ->setStatusCode(200);
    }

    public function denegar(Request $request, string $solicitud_id): JsonResponse
    {
        $participacion = $this->solicitudes->decidir($request->user(), $solicitud_id, false);

        return (new ParticipacionOutResource($participacion))
            ->response()
            ->setStatusCode(200);
    }

    public function cotizar(CotizacionStoreRequest $request, string $solicitud_id): JsonResponse
    {
        $cotizacion = $this->cotizaciones->cotizar($request->user(), $solicitud_id, $request->validated());

        return response()->json($cotizacion, 201);
    }

    public function cotizaciones(Request $request, string $solicitud_id): JsonResponse
    {
        $lista = $this->cotizaciones->listarCotizaciones($request->user(), $solicitud_id);

        return response()->json($lista);
    }
}
