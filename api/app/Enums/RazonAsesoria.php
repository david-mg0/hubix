<?php

namespace App\Enums;

enum RazonAsesoria: string
{
    case Compras = 'compras';
    case Seguridad = 'seguridad';
    case Respaldos = 'respaldos';
    case Red = 'red';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Compras => 'Compras',
            self::Seguridad => 'Seguridad',
            self::Respaldos => 'Respaldos',
            self::Red => 'Red',
            self::Otro => 'Otra asesoría',
        };
    }
}
