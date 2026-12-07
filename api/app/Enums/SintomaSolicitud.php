<?php

namespace App\Enums;

enum SintomaSolicitud: string
{
    case NoEnciende = 'no_enciende';
    case Lento = 'lento';
    case SinInternet = 'sin_internet';
    case ErrorPantalla = 'error_pantalla';
    case Virus = 'virus';
    case NoSeguro = 'no_seguro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::NoEnciende => 'No enciende',
            self::Lento => 'Va lento',
            self::SinInternet => 'No hay internet',
            self::ErrorPantalla => 'Error en pantalla',
            self::Virus => 'Virus o amenaza',
            self::NoSeguro => 'No estoy seguro',
        };
    }
}
