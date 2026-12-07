<?php

namespace App\Http\Resources\CatalogoGeo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PuntoGeocodificadoOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'latitud' => $this->resource['latitud'],
            'longitud' => $this->resource['longitud'],
            'etiqueta' => $this->resource['etiqueta'],
            'estado' => $this->resource['geocodificacion']->estado,
            'detalle' => $this->resource['geocodificacion']->detalle,
        ];
    }
}
