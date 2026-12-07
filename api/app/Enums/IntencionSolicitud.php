<?php

namespace App\Enums;

enum IntencionSolicitud: string
{
    case Arreglar = 'arreglar';
    case Diagnosticar = 'diagnosticar';
    case Instalar = 'instalar';
    case Asesoria = 'asesoria';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Arreglar => 'Que lo revisen y lo dejen funcionando',
            self::Diagnosticar => 'Solo diagnóstico',
            self::Instalar => 'Instalar o configurar algo nuevo',
            self::Asesoria => 'Asesoría',
        };
    }

    public function texto(): string
    {
        return match ($this) {
            self::Arreglar => 'Hay un equipo o un sistema que ya no trabaja bien.',
            self::Diagnosticar => 'Que me digan qué tiene, sin compromiso de reparación.',
            self::Instalar => 'Aún no está; red, cámaras, Windows, punto de venta, etc.',
            self::Asesoria => 'Orientación (qué comprar, cómo dejar la red o los respaldos). Sin visita de reparación.',
        };
    }
}
