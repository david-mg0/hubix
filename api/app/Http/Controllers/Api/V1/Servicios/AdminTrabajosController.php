<?php

namespace App\Http\Controllers\Api\V1\Servicios;

use App\Http\Controllers\Controller;
use App\Http\Requests\Servicios\CerrarReclamacionRequest;
use App\Http\Requests\Servicios\MarcaCasoRequest;
use App\Services\Compartido\AuditoriaService;
use App\Services\Servicios\TrabajosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminTrabajosController extends Controller
{
    public function __construct(
        private readonly TrabajosService $trabajos,
        private readonly AuditoriaService $auditoria,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $etapa = $request->query('etapa');
        $reclamacion = $request->query('reclamacion');
        $cierre = $request->query('cierre');
        $marca = $request->query('marca');
        $q = $request->query('q');

        $filas = $this->trabajos->listarTrabajos(
            etapa: is_string($etapa) ? $etapa : null,
            reclamacion: is_string($reclamacion) ? $reclamacion : null,
            cierre: is_string($cierre) ? $cierre : null,
            marca: is_string($marca) ? $marca : null,
            q: is_string($q) ? $q : null,
        );

        return response()->json($filas);
    }

    public function show(Request $request, string $solicitud_id): JsonResponse
    {
        $expediente = $this->trabajos->obtenerExpediente($solicitud_id);
        if ($expediente['historial_perfiles'] !== null) {
            $this->auditoria->registrarEvento(
                $request->user()->id,
                'consulta_historial',
                'solicitud',
                $solicitud_id,
                'historial acotado de ambos perfiles del caso',
            );
        }

        return response()->json($expediente);
    }

    public function cerrarReclamacion(
        CerrarReclamacionRequest $request,
        string $solicitud_id,
        string $reclamacion_id,
    ): JsonResponse {
        $expediente = $this->trabajos->cerrarReclamacionDelCaso(
            $solicitud_id,
            $reclamacion_id,
            $request->validated(),
        );

        return response()->json($expediente);
    }

    public function registrarMarca(MarcaCasoRequest $request, string $solicitud_id): JsonResponse
    {
        $expediente = $this->trabajos->registrarMarcaDelCaso(
            $solicitud_id,
            $request->validated(),
        );

        return response()->json($expediente, 201);
    }
}
