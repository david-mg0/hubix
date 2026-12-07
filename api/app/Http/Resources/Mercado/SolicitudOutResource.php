<?php

namespace App\Http\Resources\Mercado;

use App\Models\EquipoComputo;
use App\Models\Evidencia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SolicitudOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $ubi = $this->ubicacion;
        $equipos = $this->equipos
            ->sortBy(fn (EquipoComputo $e) => mb_strtolower($e->nombre))
            ->map(fn (EquipoComputo $e) => (new EquipoOutResource($e))->toArray($request))
            ->values()
            ->all();

        $fotos = $this->evidencias
            ->sortBy('orden')
            ->map(fn (Evidencia $ev) => [
                'id' => $ev->id,
                'url' => $ev->url,
                'public_id' => $ev->public_id,
                'orden' => $ev->orden,
            ])
            ->values()
            ->all();

        return [
            'id' => $this->id,
            'titulo' => $this->titulo,
            'descripcion' => $this->descripcion,
            'categoria_id' => $this->categoria_id,
            'categoria' => $this->categoria?->nombre ?? '',
            'estado' => $this->estado?->value ?? $this->estado,
            'datos_cerrados' => (bool) $this->datos_cerrados,
            'creado_en' => $this->creado_en?->toJSON(),
            'ubicacion' => $ubi ? [
                'id' => $ubi->id,
                'calle_numero' => $ubi->calle_numero,
                'colonia' => $ubi->colonia,
                'ciudad' => $ubi->ciudad,
                'estado' => $ubi->estado,
                'codigo_postal' => $ubi->codigo_postal,
                'latitud' => $ubi->latitud,
                'longitud' => $ubi->longitud,
            ] : null,
            'equipos' => $equipos,
            'clasificacion_pendiente' => (bool) $this->clasificacion_pendiente,
            'intencion' => $this->intencion ?: 'arreglar',
            'sintoma' => $this->sintoma,
            'fotos' => $fotos,
            'sin_cobertura' => (bool) ($this->getAttribute('sin_cobertura') ?? false),
        ];
    }
}
