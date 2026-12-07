<?php

namespace App\Services\Compartido;

use App\Models\Auditoria;

class AuditoriaService
{
    public function registrarEvento(
        ?string $actorUsuarioId,
        string $accion,
        string $entidad,
        ?string $entidadId = null,
        ?string $detalle = null,
    ): Auditoria {
        return Auditoria::create([
            'actor_usuario_id' => $actorUsuarioId,
            'accion' => $accion,
            'entidad' => $entidad,
            'entidad_id' => $entidadId,
            'detalle' => $detalle,
            'creado_en' => now(),
        ]);
    }
}
