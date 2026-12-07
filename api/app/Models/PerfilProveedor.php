<?php

namespace App\Models;

use App\Enums\TipoPerfilProveedor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PerfilProveedor extends Model
{
    use HasUuids;

    protected $table = 'perfil_proveedor';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tipo' => TipoPerfilProveedor::class,
            'bloqueado' => 'boolean',
            'conteo_marcas' => 'integer',
            'advertencias_ciclo' => 'integer',
            'creado_en' => 'datetime',
        ];
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class, 'perfil_proveedor_id');
    }

    public function ubicacion(): HasOne
    {
        return $this->hasOne(Ubicacion::class, 'perfil_proveedor_id');
    }

    public function categorias(): BelongsToMany
    {
        return $this->belongsToMany(
            CategoriaServicio::class,
            'perfil_proveedor_categoria',
            'perfil_proveedor_id',
            'categoria_id'
        );
    }

    public function intenciones(): HasMany
    {
        return $this->hasMany(PerfilProveedorIntencion::class, 'perfil_proveedor_id');
    }

    public function razones(): HasMany
    {
        return $this->hasMany(PerfilProveedorRazon::class, 'perfil_proveedor_id');
    }

    public function participaciones(): HasMany
    {
        return $this->hasMany(Participacion::class, 'perfil_proveedor_id');
    }

    public function cotizaciones(): HasMany
    {
        return $this->hasMany(Cotizacion::class, 'perfil_proveedor_id');
    }

    public function servicios(): HasMany
    {
        return $this->hasMany(Servicio::class, 'perfil_proveedor_id');
    }

    public function sanciones(): HasMany
    {
        return $this->hasMany(Sancion::class, 'perfil_proveedor_id');
    }

    public function reportes(): HasMany
    {
        return $this->hasMany(Reporte::class, 'perfil_proveedor_id');
    }
}
