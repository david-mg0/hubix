<?php

namespace App\Http\Controllers\Api\V1\CatalogoGeo;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogoGeo\ReporteOutResource;
use App\Services\CatalogoGeo\ReportesService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReportesController extends Controller
{
    public function __construct(private readonly ReportesService $reportes) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filas = $this->reportes->listarReportesPerfil($request->user());

        return ReporteOutResource::collection($filas);
    }
}
