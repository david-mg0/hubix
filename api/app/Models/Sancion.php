<?php

namespace App\Models;

use App\Enums\CodigoMarca;
use App\Enums\TipoMarca;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Sancion extends Model
{
    use HasUuids;

    protected $table = 'sancion';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tipo' => TipoMarca::class,
            'codigo' => CodigoMarca::class,
            'creada_en' => 'datetime',
        ];
    }

    public function perfilCliente(): BelongsTo
    {
        return $this->belongsTo(PerfilCliente::class, 'perfil_cliente_id');
    }

    public function perfilProveedor(): BelongsTo
    {
        return $this->belongsTo(PerfilProveedor::class, 'perfil_proveedor_id');
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class, 'servicio_id');
    }

    public function reclamacion(): BelongsTo
    {
        return $this->belongsTo(Reclamacion::class, 'reclamacion_id');
    }
}
