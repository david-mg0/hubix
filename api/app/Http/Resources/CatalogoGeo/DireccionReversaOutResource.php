<?php

namespace App\Http\Resources\CatalogoGeo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DireccionReversaOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'calle' => $this->resource['calle'],
            'colonia' => $this->resource['colonia'],
            'ciudad' => $this->resource['ciudad'],
            'estado' => $this->resource['estado'],
            'codigo_postal' => $this->resource['codigo_postal'],
            'etiqueta' => $this->resource['etiqueta'],
            'geocodificacion' => $this->resource['geocodificacion']->estado,
            'detalle' => $this->resource['geocodificacion']->detalle,
        ];
    }
}
