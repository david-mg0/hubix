<?php

namespace App\Enums;

enum ModalidadServicio: string
{
    case EnSitio = 'en_sitio';
    case Remoto = 'remoto';

    public function etiqueta(): string
    {
        return match ($this) {
            self::EnSitio => 'En sitio',
            self::Remoto => 'Remoto',
        };
    }
}
