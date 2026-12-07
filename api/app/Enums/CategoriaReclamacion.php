<?php

namespace App\Enums;

enum CategoriaReclamacion: string
{
    case SinIniciar = 'sin_iniciar';
    case InformePendiente = 'informe_pendiente';
    case EstancadoEnCurso = 'estancado_en_curso';
    case AlcanceDistinto = 'alcance_distinto';
    case ImpedimentoEjecucion = 'impedimento_ejecucion';
    case CancelacionServicio = 'cancelacion_servicio';

    public function etiqueta(): string
    {
        return match ($this) {
            self::SinIniciar => 'Servicio asignado sin iniciar',
            self::InformePendiente => 'Informe de servicio no completado',
            self::EstancadoEnCurso => 'Servicio en curso sin avanzar',
            self::AlcanceDistinto => 'El trabajo pedido no corresponde a la solicitud',
            self::ImpedimentoEjecucion => 'Impedimento para realizar el servicio',
            self::CancelacionServicio => 'Cancelación del servicio',
        };
    }
}
