<?php

namespace App\Http\Resources\CatalogoGeo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MapaOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $punto = $this->resource['punto'];

        return [
            'latitud' => $punto['latitud'],
            'longitud' => $punto['longitud'],
            'etiqueta' => $punto['etiqueta'],
            'mapa_url' => $punto['mapa_url'],
            'tesela_url' => $this->resource['tesela_url'],
            'atribucion' => $this->resource['atribucion'],
            'estado' => $punto['geocodificacion']->estado,
            'detalle' => $punto['geocodificacion']->detalle,
        ];
    }
}
