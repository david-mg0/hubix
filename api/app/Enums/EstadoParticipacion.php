<?php

namespace App\Enums;

enum EstadoParticipacion: string
{
    case Pendiente = 'pendiente';
    case Rechazada = 'rechazada';
    case Aceptada = 'aceptada';
    case Vencida = 'vencida';
    case Retirada = 'retirada';
    case Cotizada = 'cotizada';
}
