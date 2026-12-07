<?php

namespace App\Services\Compartido;

use App\Enums\IntencionSolicitud;
use App\Enums\RazonAsesoria;
use App\Enums\RazonInstalar;
use App\Enums\SintomaSolicitud;

class ClasificacionHelper
{
    public const CATEGORIA_PARAGUAS = 'Soporte técnico';

    public const CATEGORIAS_SERVICIO = [
        'Hardware',
        'Software',
        'Redes',
        'Ciberseguridad',
        self::CATEGORIA_PARAGUAS,
    ];

    public static function categoriaPorSintoma(?string $sintoma): ?string
    {
        $clave = $sintoma !== null && $sintoma !== '' ? SintomaSolicitud::tryFrom($sintoma) : null;
        if ($clave === null) {
            return null;
        }

        return match ($clave) {
            SintomaSolicitud::NoEnciende => 'Hardware',
            SintomaSolicitud::Lento, SintomaSolicitud::ErrorPantalla => 'Software',
            SintomaSolicitud::SinInternet => 'Redes',
            SintomaSolicitud::Virus => 'Ciberseguridad',
            SintomaSolicitud::NoSeguro => self::CATEGORIA_PARAGUAS,
        };
    }

    public static function razonesDe(?string $intencion): array
    {
        $clave = $intencion !== null && $intencion !== '' ? IntencionSolicitud::tryFrom($intencion) : null;

        return match ($clave) {
            IntencionSolicitud::Arreglar, IntencionSolicitud::Diagnosticar => array_map(fn ($e) => $e->value, SintomaSolicitud::cases()),
            IntencionSolicitud::Instalar => array_map(fn ($e) => $e->value, RazonInstalar::cases()),
            IntencionSolicitud::Asesoria => array_map(fn ($e) => $e->value, RazonAsesoria::cases()),
            default => [],
        };
    }

    public static function categoriaSugerida(?string $intencion, ?string $razon): ?string
    {
        if ($razon === null || $razon === '') {
            return null;
        }
        $clave = ($intencion !== null && $intencion !== '' ? IntencionSolicitud::tryFrom($intencion) : null)
            ?? IntencionSolicitud::Arreglar;

        return match ($clave) {
            IntencionSolicitud::Arreglar, IntencionSolicitud::Diagnosticar => self::categoriaPorSintoma($razon),
            IntencionSolicitud::Instalar => match (RazonInstalar::tryFrom($razon)) {
                RazonInstalar::Red, RazonInstalar::Camaras => 'Redes',
                RazonInstalar::Software, RazonInstalar::Pos => 'Software',
                RazonInstalar::Otro => self::CATEGORIA_PARAGUAS,
                default => null,
            },
            IntencionSolicitud::Asesoria => match (RazonAsesoria::tryFrom($razon)) {
                RazonAsesoria::Seguridad => 'Ciberseguridad',
                RazonAsesoria::Red => 'Redes',
                RazonAsesoria::Compras, RazonAsesoria::Respaldos, RazonAsesoria::Otro => self::CATEGORIA_PARAGUAS,
                default => null,
            },
        };
    }

    public static function esClasificacionPendiente(?string $sintoma, bool $marcado, ?string $intencion = null): bool
    {
        if ($marcado) {
            return true;
        }
        $clave = ($intencion !== null && $intencion !== '' ? IntencionSolicitud::tryFrom($intencion) : null)
            ?? IntencionSolicitud::Arreglar;

        if (in_array($clave, [IntencionSolicitud::Arreglar, IntencionSolicitud::Diagnosticar], true)) {
            return $sintoma === SintomaSolicitud::NoSeguro->value;
        }
        if (in_array($clave, [IntencionSolicitud::Instalar, IntencionSolicitud::Asesoria], true)) {
            return $sintoma === 'otro';
        }

        return false;
    }

    public static function etiquetaIntencion(?string $intencion): ?string
    {
        if ($intencion === null || $intencion === '') {
            return null;
        }

        return IntencionSolicitud::tryFrom($intencion)?->etiqueta();
    }

    public static function etiquetaRazon(?string $intencion, ?string $razon): ?string
    {
        if ($razon === null || $razon === '') {
            return null;
        }
        $clave = ($intencion !== null && $intencion !== '' ? IntencionSolicitud::tryFrom($intencion) : null)
            ?? IntencionSolicitud::Arreglar;

        return match ($clave) {
            IntencionSolicitud::Arreglar, IntencionSolicitud::Diagnosticar => SintomaSolicitud::tryFrom($razon)?->etiqueta() ?? $razon,
            IntencionSolicitud::Instalar => RazonInstalar::tryFrom($razon)?->etiqueta() ?? $razon,
            IntencionSolicitud::Asesoria => RazonAsesoria::tryFrom($razon)?->etiqueta() ?? $razon,
        };
    }

    public static function guiaSintomas(): array
    {
        $ejemplos = [
            'no_enciende' => 'No da imagen, no responde el botón o se apaga solo.',
            'lento' => 'Tarda en abrir programas o se congela.',
            'sin_internet' => 'No carga páginas, el Wi-Fi no aparece o el cable no da red.',
            'error_pantalla' => 'Un recuadro de error, pantalla azul o la app no abre.',
            'virus' => 'Aviso de amenaza, anuncios raros o archivos cifrados.',
            'no_seguro' => 'Publicamos en soporte técnico y el proveedor ve que falta clasificar.',
        ];

        return array_map(fn (SintomaSolicitud $s) => [
            'valor' => $s->value,
            'etiqueta' => $s->etiqueta(),
            'categoria' => self::categoriaPorSintoma($s->value),
            'ejemplo' => $ejemplos[$s->value],
        ], SintomaSolicitud::cases());
    }

    public static function guiaPublicacion(): array
    {
        $sintomas = self::guiaSintomas();
        $ejInstalar = [
            'red' => 'Cableado, Wi-Fi, puntos de red.',
            'camaras' => 'Cámaras y grabación.',
            'software' => 'Windows, Office, sistema de oficina.',
            'pos' => 'Punto de venta o caja.',
            'otro' => 'Otra instalación; el proveedor ve clasificación pendiente.',
        ];
        $ejAsesoria = [
            'compras' => 'Qué equipo o licencia conviene.',
            'seguridad' => 'Contraseñas, amenazas, endurecer.',
            'respaldos' => 'Copias y recuperación.',
            'red' => 'Cómo dejar internet o Wi-Fi.',
            'otro' => 'Otra asesoría; el proveedor ve clasificación pendiente.',
        ];

        return [
            'intenciones' => array_map(fn (IntencionSolicitud $i) => [
                'valor' => $i->value,
                'etiqueta' => $i->etiqueta(),
                'texto' => $i->texto(),
            ], IntencionSolicitud::cases()),
            'sintomas' => $sintomas,
            'razones' => [
                IntencionSolicitud::Arreglar->value => $sintomas,
                IntencionSolicitud::Diagnosticar->value => $sintomas,
                IntencionSolicitud::Instalar->value => array_map(fn (RazonInstalar $r) => [
                    'valor' => $r->value,
                    'etiqueta' => $r->etiqueta(),
                    'categoria' => self::categoriaSugerida(IntencionSolicitud::Instalar->value, $r->value),
                    'ejemplo' => $ejInstalar[$r->value],
                ], RazonInstalar::cases()),
                IntencionSolicitud::Asesoria->value => array_map(fn (RazonAsesoria $r) => [
                    'valor' => $r->value,
                    'etiqueta' => $r->etiqueta(),
                    'categoria' => self::categoriaSugerida(IntencionSolicitud::Asesoria->value, $r->value),
                    'ejemplo' => $ejAsesoria[$r->value],
                ], RazonAsesoria::cases()),
            ],
        ];
    }
}
