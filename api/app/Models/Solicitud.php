<?php

namespace App\Models;

use App\Enums\EstadoSolicitud;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Solicitud extends Model
{
    use HasUuids;

    protected $table = 'solicitud';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'estado' => EstadoSolicitud::class,
            'datos_cerrados' => 'boolean',
            'clasificacion_pendiente' => 'boolean',
            'creado_en' => 'datetime',
        ];
    }

    public function perfilCliente(): BelongsTo
    {
        return $this->belongsTo(PerfilCliente::class, 'perfil_cliente_id');
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaServicio::class, 'categoria_id');
    }

    public function dirigidaA(): BelongsTo
    {
        return $this->belongsTo(PerfilProveedor::class, 'dirigida_a_perfil_proveedor_id');
    }

    public function ubicacion(): HasOne
    {
        return $this->hasOne(Ubicacion::class, 'solicitud_id');
    }

    public function equipos(): BelongsToMany
    {
        return $this->belongsToMany(EquipoComputo::class, 'solicitud_equipo', 'solicitud_id', 'equipo_id');
    }

    public function participaciones(): HasMany
    {
        return $this->hasMany(Participacion::class, 'solicitud_id');
    }

    public function cotizaciones(): HasMany
    {
        return $this->hasMany(Cotizacion::class, 'solicitud_id');
    }

    public function servicio(): HasOne
    {
        return $this->hasOne(Servicio::class, 'solicitud_id');
    }

    public function evidencias(): HasMany
    {
        return $this->hasMany(Evidencia::class, 'solicitud_id')->orderBy('orden');
    }
}
