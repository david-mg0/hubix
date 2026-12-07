<?php

namespace App\Models;

use App\Enums\EstadoServicio;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Servicio extends Model
{
    use HasUuids;

    protected $table = 'servicio';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'estado' => EstadoServicio::class,
            'creado_en' => 'datetime',
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class, 'solicitud_id');
    }

    public function cotizacion(): BelongsTo
    {
        return $this->belongsTo(Cotizacion::class, 'cotizacion_id');
    }

    public function perfilProveedor(): BelongsTo
    {
        return $this->belongsTo(PerfilProveedor::class, 'perfil_proveedor_id');
    }

    public function tecnico(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'tecnico_usuario_id');
    }

    public function historial(): HasOne
    {
        return $this->hasOne(HistorialServicio::class, 'servicio_id');
    }

    public function calificaciones(): HasMany
    {
        return $this->hasMany(Calificacion::class, 'servicio_id');
    }

    public function reclamaciones(): HasMany
    {
        return $this->hasMany(Reclamacion::class, 'servicio_id');
    }
}
