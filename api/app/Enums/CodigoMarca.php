<?php

namespace App\Enums;

enum CodigoMarca: string
{
    case ReiteracionVencimiento24h = 'reiteracion_vencimiento_24h';
    case ServicioSinIniciar = 'servicio_sin_iniciar';
    case InformeNoCompletado = 'informe_no_completado';
    case CancelacionReiteradaServicio = 'cancelacion_reiterada_servicio';
    case UsoIndebidoReclamacion = 'uso_indebido_reclamacion';
    case AlcanceDistintoSolicitud = 'alcance_distinto_solicitud';

    public function etiqueta(): string
    {
        return match ($this) {
            self::ReiteracionVencimiento24h => 'Reiteración de vencimientos sin cotizar',
            self::ServicioSinIniciar => 'Servicio asignado sin iniciar',
            self::InformeNoCompletado => 'Informe de servicio no completado',
            self::CancelacionReiteradaServicio => 'Cancelación reiterada de servicio',
            self::UsoIndebidoReclamacion => 'Uso indebido de reclamación',
            self::AlcanceDistintoSolicitud => 'El trabajo pedido no corresponde a la solicitud',
        };
    }

    public function aplicaA(TipoCuenta $tipoCuenta): bool
    {
        $proveedores = [TipoCuenta::Proveedor, TipoCuenta::Empresa, TipoCuenta::Negocio];
        $clientes = [TipoCuenta::Cliente];
        $ambos = [...$clientes, ...$proveedores];

        return match ($this) {
            self::ReiteracionVencimiento24h,
            self::ServicioSinIniciar,
            self::InformeNoCompletado => in_array($tipoCuenta, $proveedores, true),
            self::CancelacionReiteradaServicio,
            self::UsoIndebidoReclamacion => in_array($tipoCuenta, $ambos, true),
            self::AlcanceDistintoSolicitud => in_array($tipoCuenta, $clientes, true),
        };
    }

    public static function delCaso(): array
    {
        return [
            self::ServicioSinIniciar,
            self::InformeNoCompletado,
            self::CancelacionReiteradaServicio,
            self::UsoIndebidoReclamacion,
            self::AlcanceDistintoSolicitud,
        ];
    }
}
