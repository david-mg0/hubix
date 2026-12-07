<?php

namespace App\Http\Resources\CatalogoGeo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ArchivoSubidoOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'estado' => $this->resource->estado,
            'detalle' => $this->resource->detalle,
            'referencia' => $this->resource->referencia,
        ];
    }
}
