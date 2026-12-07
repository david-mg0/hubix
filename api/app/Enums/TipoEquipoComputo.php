<?php

namespace App\Enums;

enum TipoEquipoComputo: string
{
    case Laptop = 'laptop';
    case Desktop = 'desktop';
    case Impresora = 'impresora';
    case Red = 'red';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Laptop => 'Laptop',
            self::Desktop => 'Escritorio',
            self::Impresora => 'Impresora',
            self::Red => 'Red',
            self::Otro => 'Otro',
        };
    }
}
