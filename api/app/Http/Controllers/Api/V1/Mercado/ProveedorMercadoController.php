<?php

namespace App\Http\Controllers\Api\V1\Mercado;

use App\Http\Controllers\Controller;
use App\Http\Resources\Mercado\MercadoSolicitudOutResource;
use App\Http\Resources\Mercado\ParticipacionOutResource;
use App\Http\Resources\Mercado\ServicioOutResource;
use App\Services\Mercado\CotizacionesService;
use App\Services\Mercado\HistorialService;
use App\Services\Mercado\SolicitudesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProveedorMercadoController extends Controller
{
    public function __construct(
        private readonly SolicitudesService $solicitudes,
        private readonly CotizacionesService $cotizaciones,
        private readonly HistorialService $historial,
    ) {}

    public function solicitudes(Request $request): JsonResponse
    {
        $intenciones = $this->normalizarListaQuery($request->query('intenciones'));
        $sintomas = $this->normalizarListaQuery($request->query('sintomas'));

        $resultado = $this->solicitudes->mercado($request->user(), $intenciones, $sintomas);

        return response()->json([
            'solicitudes' => MercadoSolicitudOutResource::collection($resultado['solicitudes'])->resolve($request),
            'avisos' => $resultado['avisos'],
        ]);
    }

    public function porCotizar(Request $request)
    {
        $lista = $this->solicitudes->porCotizar($request->user());

        return MercadoSolicitudOutResource::collection($lista);
    }

    public function retirar(Request $request, string $participacion_id): ParticipacionOutResource
    {
        $participacion = $this->solicitudes->retirar($request->user(), $participacion_id);

        return new ParticipacionOutResource($participacion);
    }

    public function elegir(Request $request, string $cotizacion_id): JsonResponse
    {
        $servicio = $this->cotizaciones->elegirCotizacion($request->user(), $cotizacion_id);

        return (new ServicioOutResource($servicio))
            ->response()
            ->setStatusCode(200);
    }

    public function rechazar(Request $request, string $cotizacion_id): JsonResponse
    {
        $cotizacion = $this->cotizaciones->rechazarCotizacion($request->user(), $cotizacion_id);

        return response()->json($cotizacion);
    }

    public function historial(Request $request): JsonResponse
    {
        return response()->json($this->historial->historialPropio($request->user()));
    }

    public function historialCliente(Request $request, string $perfil_cliente_id): JsonResponse
    {
        return response()->json($this->historial->historialClienteAcotado($request->user(), $perfil_cliente_id));
    }

    private function normalizarListaQuery(mixed $valor): ?array
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (is_array($valor)) {
            $limpio = array_values(array_filter(array_map('strval', $valor), fn ($v) => $v !== ''));

            return $limpio !== [] ? $limpio : null;
        }

        return [(string) $valor];
    }
}
