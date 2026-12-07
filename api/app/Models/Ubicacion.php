<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ubicacion extends Model
{
    use HasUuids;

    protected $table = 'ubicacion';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'latitud' => 'float',
            'longitud' => 'float',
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

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class, 'solicitud_id');
    }
}
