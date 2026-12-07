<?php

namespace App\Enums;

enum RazonInstalar: string
{
    case Red = 'red';
    case Camaras = 'camaras';
    case Software = 'software';
    case Pos = 'pos';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Red => 'Red',
            self::Camaras => 'Cámaras',
            self::Software => 'Software',
            self::Pos => 'Punto de venta',
            self::Otro => 'Otra instalación',
        };
    }
}
