<?php

namespace App\Http\Resources\CatalogoGeo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FotoOutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'] ?? null,
            'url' => $this->resource['url'],
            'public_id' => $this->resource['public_id'] ?? null,
            'orden' => $this->resource['orden'] ?? 0,
        ];
    }
}
