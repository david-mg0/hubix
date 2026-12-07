<?php

namespace App\Http\Resources\Servicios;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CalificacionOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'servicio_id' => $this->servicio_id,
            'lado' => $this->lado?->value ?? $this->lado,
            'valor' => (string) $this->valor,
            'comentario' => $this->comentario,
            'es_automatica' => (bool) $this->es_automatica,
        ];
    }
}
