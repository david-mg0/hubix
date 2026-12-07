<?php

namespace App\Http\Resources\Mercado;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EquipoOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'perfil_cliente_id' => $this->perfil_cliente_id,
            'nombre' => $this->nombre,
            'tipo' => $this->tipo?->value ?? ($this->tipo ?? 'otro'),
            'marca' => $this->marca,
            'modelo' => $this->modelo,
            'estado' => $this->estado?->value ?? $this->estado,
        ];
    }
}
