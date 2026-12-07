<?php

namespace App\Services\Mercado;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Models\Cotizacion;
use App\Models\Participacion;
use App\Models\Servicio;
use App\Models\Solicitud;

class SolicitudesActivasService
{
    public const MOTIVO_SOLICITUDES_ACTIVAS = 'Hay solicitudes de servicio activas en este perfil. Ciérralas o espera a que terminen antes de pedir el cambio de tipo de cuenta.';

    public const ESTADOS_SOLICITUD_ACTIVA = [
        EstadoSolicitud::Abierta->value,
        EstadoSolicitud::Asignada->value,
    ];

    public const ESTADOS_SERVICIO_ACTIVO = [
        EstadoServicio::Pendiente->value,
        EstadoServicio::EnCurso->value,
        EstadoServicio::PendienteHistorial->value,
    ];

    private const PARTICIPACION_EN_FLUJO = [
        EstadoParticipacion::Aceptada->value,
        EstadoParticipacion::Cotizada->value,
    ];

    private const COTIZACION_VIGENTE = [
        EstadoCotizacion::Enviada->value,
        EstadoCotizacion::Aceptada->value,
    ];

    public function contarSolicitudesActivasPerfil(
        ?string $perfilProveedorId = null,
        ?string $perfilClienteId = null,
    ): int {
        $ids = [];
        $activas = Solicitud::whereIn('estado', self::ESTADOS_SOLICITUD_ACTIVA)
            ->get()
            ->keyBy('id');

        if ($perfilClienteId !== null) {
            foreach ($activas as $sol) {
                if ($sol->perfil_cliente_id === $perfilClienteId) {
                    $ids[$sol->id] = true;
                }
            }
        }

        if ($perfilProveedorId !== null) {
            $servicios = Servicio::where('perfil_proveedor_id', $perfilProveedorId)
                ->whereIn('estado', self::ESTADOS_SERVICIO_ACTIVO)
                ->get();
            foreach ($servicios as $srv) {
                if ($activas->has($srv->solicitud_id)) {
                    $ids[$srv->solicitud_id] = true;
                }
            }

            $cotizaciones = Cotizacion::where('perfil_proveedor_id', $perfilProveedorId)
                ->whereIn('estado', self::COTIZACION_VIGENTE)
                ->get();
            foreach ($cotizaciones as $cot) {
                if ($activas->has($cot->solicitud_id)) {
                    $ids[$cot->solicitud_id] = true;
                }
            }

            $participaciones = Participacion::where('perfil_proveedor_id', $perfilProveedorId)
                ->whereIn('estado', self::PARTICIPACION_EN_FLUJO)
                ->get();
            foreach ($participaciones as $par) {
                $sol = $activas->get($par->solicitud_id);
                if ($sol !== null && $sol->estado === EstadoSolicitud::Abierta) {
                    $ids[$sol->id] = true;
                }
            }
        }

        return count($ids);
    }

    public function perfilTieneSolicitudesActivas(
        ?string $perfilProveedorId = null,
        ?string $perfilClienteId = null,
    ): bool {
        return $this->contarSolicitudesActivasPerfil($perfilProveedorId, $perfilClienteId) > 0;
    }
}
