<?php

namespace App\Enums;

enum EstadoServicio: string
{
    case Pendiente = 'pendiente';
    case EnCurso = 'en_curso';
    case PendienteHistorial = 'pendiente_historial';
    case Cerrado = 'cerrado';
    case Cancelado = 'cancelado';

    public function publico(): string
    {
        return $this === self::PendienteHistorial ? 'pendiente_informe' : $this->value;
    }
}
