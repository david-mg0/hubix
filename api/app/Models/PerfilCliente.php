<?php

namespace App\Models;

use App\Enums\TipoPerfilCliente;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PerfilCliente extends Model
{
    use HasUuids;

    protected $table = 'perfil_cliente';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tipo' => TipoPerfilCliente::class,
            'bloqueado' => 'boolean',
            'conteo_marcas' => 'integer',
            'advertencias_ciclo' => 'integer',
            'creado_en' => 'datetime',
        ];
    }

    public function usuario(): HasOne
    {
        return $this->hasOne(Usuario::class, 'perfil_cliente_id');
    }

    public function ubicacion(): HasOne
    {
        return $this->hasOne(Ubicacion::class, 'perfil_cliente_id');
    }

    public function equipos(): HasMany
    {
        return $this->hasMany(EquipoComputo::class, 'perfil_cliente_id');
    }

    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'perfil_cliente_id');
    }

    public function sanciones(): HasMany
    {
        return $this->hasMany(Sancion::class, 'perfil_cliente_id');
    }

    public function reportes(): HasMany
    {
        return $this->hasMany(Reporte::class, 'perfil_cliente_id');
    }
}
