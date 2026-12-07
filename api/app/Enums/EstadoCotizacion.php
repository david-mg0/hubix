<?php

namespace App\Enums;

enum EstadoCotizacion: string
{
    case Enviada = 'enviada';
    case Aceptada = 'aceptada';
    case Rechazada = 'rechazada';
    case Descartada = 'descartada';
}
