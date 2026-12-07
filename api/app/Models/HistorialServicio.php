<?php

namespace App\Models;

use App\Enums\TipoHistorial;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HistorialServicio extends Model
{
    use HasUuids;

    protected $table = 'historial_servicio';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tipo' => TipoHistorial::class,
            'fecha' => 'datetime',
        ];
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class, 'servicio_id');
    }

    public function tecnico(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'tecnico_usuario_id');
    }

    public function evidencias(): HasMany
    {
        return $this->hasMany(Evidencia::class, 'historial_servicio_id')->orderBy('orden');
    }
}
