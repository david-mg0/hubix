<?php

namespace App\Http\Resources\CatalogoGeo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReporteOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'perfil_cliente_id' => $this->perfil_cliente_id,
            'perfil_proveedor_id' => $this->perfil_proveedor_id,
            'accion' => $this->accion,
            'metrica' => $this->metrica,
            'valor' => $this->valor,
            'fecha' => $this->fecha?->toJSON(),
        ];
    }
}
