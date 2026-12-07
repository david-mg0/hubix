<?php

namespace App\Enums;

enum EstadoEquipoComputo: string
{
    case Activo = 'activo';
    case EnMantenimiento = 'en_mantenimiento';
    case Inactivo = 'inactivo';
}
