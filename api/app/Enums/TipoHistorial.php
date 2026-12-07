<?php

namespace App\Enums;

enum TipoHistorial: string
{
    case Diagnostico = 'diagnostico';
    case Mantenimiento = 'mantenimiento';
    case CambioDePieza = 'cambio_de_pieza';
    case Instalacion = 'instalacion';
    case Asesoria = 'asesoria';
    case OtroServicio = 'otro_servicio';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Diagnostico => 'Diagnóstico',
            self::Mantenimiento => 'Mantenimiento',
            self::CambioDePieza => 'Cambio de pieza',
            self::Instalacion => 'Instalación',
            self::Asesoria => 'Asesoría',
            self::OtroServicio => 'Otro servicio',
        };
    }

    public static function sugeridoPorIntencion(?string $intencion): self
    {
        return match ($intencion) {
            IntencionSolicitud::Diagnosticar->value => self::Diagnostico,
            IntencionSolicitud::Instalar->value => self::Instalacion,
            IntencionSolicitud::Asesoria->value => self::Asesoria,
            default => self::Mantenimiento,
        };
    }
}
