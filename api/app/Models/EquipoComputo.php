<?php

namespace App\Models;

use App\Enums\EstadoEquipoComputo;
use App\Enums\TipoEquipoComputo;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class EquipoComputo extends Model
{
    use HasUuids;

    protected $table = 'equipo_computo';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tipo' => TipoEquipoComputo::class,
            'estado' => EstadoEquipoComputo::class,
        ];
    }

    public function perfilCliente(): BelongsTo
    {
        return $this->belongsTo(PerfilCliente::class, 'perfil_cliente_id');
    }

    public function solicitudes(): BelongsToMany
    {
        return $this->belongsToMany(Solicitud::class, 'solicitud_equipo', 'equipo_id', 'solicitud_id');
    }
}
