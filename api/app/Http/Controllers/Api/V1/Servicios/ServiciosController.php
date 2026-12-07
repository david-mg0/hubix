<?php

namespace App\Http\Controllers\Api\V1\Servicios;

use App\Http\Controllers\Controller;
use App\Http\Requests\Servicios\AbrirReclamacionRequest;
use App\Http\Requests\Servicios\CalificacionRequest;
use App\Http\Requests\Servicios\InformeRequest;
use App\Http\Requests\Servicios\TecnicoRequest;
use App\Http\Resources\Servicios\CalificacionOutResource;
use App\Http\Resources\Servicios\ServicioOutResource;
use App\Services\Servicios\FlujoServiciosService;
use App\Services\Servicios\ReclamacionesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServiciosController extends Controller
{
    public function __construct(
        private readonly FlujoServiciosService $flujo,
        private readonly ReclamacionesService $reclamaciones,
    ) {}

    public function show(Request $request, string $servicio_id): JsonResponse
    {
        $detalle = $this->flujo->obtenerServicio($request->user(), $servicio_id);

        return response()->json($detalle);
    }

    public function asignarTecnico(TecnicoRequest $request, string $servicio_id): ServicioOutResource
    {
        $servicio = $this->flujo->asignarTecnico(
            $request->user(),
            $servicio_id,
            $request->validated('tecnico_usuario_id'),
        );

        return new ServicioOutResource($servicio);
    }

    public function iniciar(Request $request, string $servicio_id): ServicioOutResource
    {
        $servicio = $this->flujo->iniciarServicio($request->user(), $servicio_id);

        return new ServicioOutResource($servicio);
    }

    public function terminar(Request $request, string $servicio_id): ServicioOutResource
    {
        $servicio = $this->flujo->terminarTrabajo($request->user(), $servicio_id);

        return new ServicioOutResource($servicio);
    }

    public function informe(InformeRequest $request, string $servicio_id): JsonResponse
    {
        $informe = $this->flujo->registrarInforme(
            $request->user(),
            $servicio_id,
            $request->validated(),
        );

        return response()->json($informe);
    }

    public function calificar(CalificacionRequest $request, string $servicio_id): CalificacionOutResource
    {
        $calificacion = $this->flujo->calificar(
            $request->user(),
            $servicio_id,
            $request->validated(),
        );

        return new CalificacionOutResource($calificacion);
    }

    public function cancelar(Request $request, string $servicio_id): ServicioOutResource
    {
        $servicio = $this->flujo->cancelarServicio($request->user(), $servicio_id);

        return new ServicioOutResource($servicio);
    }

    public function abrirReclamacion(AbrirReclamacionRequest $request, string $servicio_id): JsonResponse
    {
        $actor = $request->user();
        $reclamacion = $this->reclamaciones->abrirReclamacion(
            $actor,
            $servicio_id,
            $request->validated('categoria'),
            $request->validated('motivo'),
        );

        return response()->json(
            $this->reclamaciones->reclamacionAOut($reclamacion, $actor),
            201,
        );
    }
}
