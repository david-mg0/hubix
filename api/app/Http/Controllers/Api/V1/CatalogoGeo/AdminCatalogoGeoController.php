<?php

namespace App\Http\Controllers\Api\V1\CatalogoGeo;

use App\Http\Controllers\Controller;
use App\Http\Requests\CatalogoGeo\AdminMapaRequest;
use App\Http\Requests\CatalogoGeo\EditarTarifaTramoRequest;
use App\Http\Requests\CatalogoGeo\ListarReportesAdminRequest;
use App\Http\Requests\CatalogoGeo\SubirArchivoAdminRequest;
use App\Http\Resources\CatalogoGeo\ArchivoSubidoOutResource;
use App\Http\Resources\CatalogoGeo\MapaOutResource;
use App\Http\Resources\CatalogoGeo\ReporteOutResource;
use App\Http\Resources\CatalogoGeo\TarifaTramoOutResource;
use App\Services\CatalogoGeo\OsmService;
use App\Services\CatalogoGeo\ReportesService;
use App\Services\CatalogoGeo\TarifasService;
use App\Services\Compartido\ArchivosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

class AdminCatalogoGeoController extends Controller
{
    public function __construct(
        private readonly ArchivosService $archivos,
        private readonly OsmService $osm,
        private readonly ReportesService $reportes,
        private readonly TarifasService $tarifas,
    ) {}

    public function subirArchivo(SubirArchivoAdminRequest $request): ArchivoSubidoOutResource
    {
        $archivo = $request->file('archivo');
        $carpeta = trim((string) ($request->validated('carpeta') ?? 'nexora')) ?: 'nexora';
        $nombre = $archivo->getClientOriginalName() ?: 'archivo.bin';

        $resultado = $this->archivos->subirContenido((string) $archivo->get(), $nombre, $carpeta);

        Log::info("administrador {$request->user()->id} subió archivo {$nombre} -> {$resultado->estado}");

        return new ArchivoSubidoOutResource($resultado);
    }

    public function mapa(AdminMapaRequest $request): MapaOutResource
    {
        $datos = $request->validated();
        $vista = $this->osm->vistaMapa(
            $datos['calle_numero'],
            $datos['colonia'],
            $datos['ciudad'],
            $datos['estado'],
            $datos['codigo_postal'],
        );

        Log::info("administrador {$request->user()->id} consultó mapa OSM ({$vista['punto']['geocodificacion']->estado})");

        return new MapaOutResource($vista);
    }

    public function reportes(ListarReportesAdminRequest $request): AnonymousResourceCollection
    {
        $datos = $request->validated();
        $filas = $this->reportes->listarReportes(
            perfilClienteId: $datos['perfil_cliente_id'] ?? null,
            perfilProveedorId: $datos['perfil_proveedor_id'] ?? null,
            limite: (int) ($datos['limite'] ?? 200),
        );

        return ReporteOutResource::collection($filas);
    }

    public function tarifas(): JsonResponse
    {
        $tramos = $this->tarifas->consultarTarifas();

        return response()->json([
            'tramos' => TarifaTramoOutResource::collection($tramos)->resolve(),
        ]);
    }

    public function editarTramo(EditarTarifaTramoRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $tramos = $this->tarifas->editarTramo(
            $datos['id'],
            $datos['porcentaje'],
            $request->user()->id,
        );

        return response()->json([
            'tramos' => TarifaTramoOutResource::collection($tramos)->resolve(),
        ]);
    }
}
