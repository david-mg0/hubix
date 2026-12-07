<?php

namespace App\Models;

use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Usuario extends Authenticatable
{
    use HasApiTokens, HasUuids;

    protected $table = 'usuario';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = [
        'contrasena_hash',
    ];

    protected function casts(): array
    {
        return [
            'tipo_cuenta' => TipoCuenta::class,
            'funcion' => FuncionProveedor::class,
            'baja_solicitada_en' => 'datetime',
            'baja_procesada_en' => 'datetime',
            'creado_en' => 'datetime',
        ];
    }

    public function getAuthPassword(): string
    {
        return $this->contrasena_hash;
    }

    public function perfilCliente(): BelongsTo
    {
        return $this->belongsTo(PerfilCliente::class, 'perfil_cliente_id');
    }

    public function perfilProveedor(): BelongsTo
    {
        return $this->belongsTo(PerfilProveedor::class, 'perfil_proveedor_id');
    }

    public function tokensRecuperacion(): HasMany
    {
        return $this->hasMany(TokenRecuperacion::class, 'usuario_id');
    }
}
