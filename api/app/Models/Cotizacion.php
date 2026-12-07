<?php

namespace App\Models;

use App\Enums\EstadoCotizacion;
use App\Enums\ModalidadServicio;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Cotizacion extends Model
{
    use HasUuids;

    protected $table = 'cotizacion';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'costo_mxn' => 'decimal:2',
            'plazo_inicio_horas' => 'integer',
            'modalidad' => ModalidadServicio::class,
            'estado' => EstadoCotizacion::class,
            'creado_en' => 'datetime',
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class, 'solicitud_id');
    }

    public function perfilProveedor(): BelongsTo
    {
        return $this->belongsTo(PerfilProveedor::class, 'perfil_proveedor_id');
    }

    public function participacion(): BelongsTo
    {
        return $this->belongsTo(Participacion::class, 'participacion_id');
    }

    public function servicio(): HasOne
    {
        return $this->hasOne(Servicio::class, 'cotizacion_id');
    }
}
