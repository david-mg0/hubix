<?php

namespace App\Services\CatalogoGeo;

use App\Models\Ubicacion;
use Illuminate\Support\Facades\Log;

class OsmUbicacionService
{
    public function __construct(private readonly OsmService $osm) {}

    public function intentarGeocodificar(Ubicacion $ubicacion): void
    {
        if (! config('nexora.osm.geocoding_enabled', true)) {
            return;
        }

        try {
            $this->osm->guardarUbicacion($ubicacion);
        } catch (\Throwable $e) {
            Log::info("OSM omitido al persistir ubicación: {$e->getMessage()}");
        }
    }
}
