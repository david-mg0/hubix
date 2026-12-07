<?php

namespace App\Http\Resources\Servicios;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServicioOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'solicitud_id' => $this->solicitud_id,
            'cotizacion_id' => $this->cotizacion_id,
            'perfil_proveedor_id' => $this->perfil_proveedor_id,
            'tecnico_usuario_id' => $this->tecnico_usuario_id,
            'estado' => $this->estado->publico(),
            'creado_en' => $this->creado_en?->toJSON(),
        ];
    }
}
