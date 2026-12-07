<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TarifaTramo extends Model
{
    use HasUuids;

    protected $table = 'tarifa_tramo';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'costo_desde_mxn' => 'decimal:2',
            'costo_hasta_mxn' => 'decimal:2',
            'porcentaje' => 'decimal:2',
            'actualizado_en' => 'datetime',
        ];
    }
}
