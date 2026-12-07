<?php

namespace App\Enums;

enum EstadoSolicitud: string
{
    case Abierta = 'abierta';
    case Asignada = 'asignada';
    case Cancelada = 'cancelada';
    case Cerrada = 'cerrada';
}
