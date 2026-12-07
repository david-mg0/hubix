<?php

namespace App\Http\Resources\Mercado;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MercadoSolicitudOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $aceptadaEn = $this->getAttribute('aceptada_en');
        $costo = $this->getAttribute('costo_mxn');

        return [
            ...(new SolicitudOutResource($this->resource))->toArray($request),
            'participacion_estado' => $this->getAttribute('participacion_estado'),
            'aceptada_en' => $aceptadaEn?->toJSON(),
            'costo_mxn' => $costo !== null ? (string) $costo : null,
            'cubre' => (bool) ($this->getAttribute('cubre') ?? true),
        ];
    }
}
