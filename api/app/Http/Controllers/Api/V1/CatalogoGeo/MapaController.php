<?php

namespace App\Http\Controllers\Api\V1\CatalogoGeo;

use App\Http\Controllers\Controller;
use App\Http\Requests\CatalogoGeo\BuscarMapaRequest;
use App\Http\Requests\CatalogoGeo\ReversaMapaRequest;
use App\Http\Resources\CatalogoGeo\DireccionReversaOutResource;
use App\Http\Resources\CatalogoGeo\PuntoGeocodificadoOutResource;
use App\Services\CatalogoGeo\OsmService;

class MapaController extends Controller
{
    public function __construct(private readonly OsmService $osm) {}

    public function buscar(BuscarMapaRequest $request): PuntoGeocodificadoOutResource
    {
        $punto = $this->osm->geocodificarConsulta((string) $request->validated('q'));

        return new PuntoGeocodificadoOutResource($punto);
    }

    public function reversa(ReversaMapaRequest $request): DireccionReversaOutResource
    {
        $lat = (float) $request->validated('lat');
        $lon = (float) $request->validated('lon');

        return new DireccionReversaOutResource($this->osm->geocodificarReversa($lat, $lon));
    }
}
