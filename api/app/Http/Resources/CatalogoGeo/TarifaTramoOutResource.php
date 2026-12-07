<?php

namespace App\Http\Resources\CatalogoGeo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TarifaTramoOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'costo_desde_mxn' => $this->costo_desde_mxn !== null
                ? number_format((float) $this->costo_desde_mxn, 2, '.', '')
                : null,
            'costo_hasta_mxn' => $this->costo_hasta_mxn !== null
                ? number_format((float) $this->costo_hasta_mxn, 2, '.', '')
                : null,
            'porcentaje' => $this->porcentaje !== null
                ? number_format((float) $this->porcentaje, 2, '.', '')
                : null,
            'actualizado_en' => $this->actualizado_en?->toJSON(),
        ];
    }
}
