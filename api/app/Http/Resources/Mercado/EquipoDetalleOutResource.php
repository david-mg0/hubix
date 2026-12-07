<?php

namespace App\Http\Resources\Mercado;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EquipoDetalleOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $equipo = $this->resource['equipo'];

        return [
            ...(new EquipoOutResource($equipo))->toArray($request),
            'historial' => $this->resource['historial'] ?? [],
        ];
    }
}
