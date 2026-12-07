<?php

namespace App\Http\Resources\Mercado;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParticipacionOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'solicitud_id' => $this->solicitud_id,
            'perfil_proveedor_id' => $this->perfil_proveedor_id,
            'estado' => $this->estado?->value ?? $this->estado,
            'aceptada_en' => $this->aceptada_en?->toJSON(),
        ];
    }
}
