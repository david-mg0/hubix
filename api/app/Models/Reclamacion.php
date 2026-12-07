<?php

namespace App\Models;

use App\Enums\CategoriaReclamacion;
use App\Enums\EstadoReclamacion;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reclamacion extends Model
{
    use HasUuids;

    protected $table = 'reclamacion';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'categoria' => CategoriaReclamacion::class,
            'estado' => EstadoReclamacion::class,
            'creada_en' => 'datetime',
            'cerrada_en' => 'datetime',
        ];
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class, 'servicio_id');
    }

    public function reclamante(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'reclamante_usuario_id');
    }
}
