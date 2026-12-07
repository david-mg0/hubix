<?php

namespace App\Http\Resources\Auth;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UsuarioOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'correo' => $this->correo,
            'telefono' => $this->telefono,
            'tipo_cuenta' => $this->tipo_cuenta?->value ?? $this->tipo_cuenta,
            'funcion' => $this->funcion?->value ?? $this->funcion,
            'perfil_cliente_id' => $this->perfil_cliente_id,
            'perfil_proveedor_id' => $this->perfil_proveedor_id,
        ];
    }
}
