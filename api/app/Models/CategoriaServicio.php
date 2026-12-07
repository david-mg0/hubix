<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CategoriaServicio extends Model
{
    use HasUuids;

    protected $table = 'categoria_servicio';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $guarded = [];

    public function proveedores(): BelongsToMany
    {
        return $this->belongsToMany(
            PerfilProveedor::class,
            'perfil_proveedor_categoria',
            'categoria_id',
            'perfil_proveedor_id'
        );
    }
}
