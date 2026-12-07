<?php

namespace App\Services\Mercado;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\ModalidadServicio;
use App\Enums\TipoCuenta;
use App\Models\Cotizacion;
use App\Models\Participacion;
use App\Models\PerfilProveedor;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Services\CatalogoGeo\ReportesService;
use App\Services\Compartido\AvisosService;
use App\Services\Compartido\ConfianzaService;
use App\Services\Compartido\PerfilesHelper;
use Illuminate\Support\Facades\DB;

class CotizacionesService
{
    public function __construct(
        private readonly VencimientosService $vencimientos,
        private readonly ConfianzaService $confianza,
        private readonly AvisosService $avisos,
        private readonly ReportesService $reportes,
    ) {}

    public function cotizar(Usuario $usuario, string $solicitudId, array $datos): array
    {
        $this->vencimientos->vencerAceptadas();
        $perfilId = PerfilesHelper::exigirProveedor($usuario);

        $solicitud = Solicitud::find($solicitudId);
        if ($solicitud === null || $solicitud->estado !== EstadoSolicitud::Abierta) {
            abort(404, 'No existe una solicitud abierta');
        }

        $participacion = Participacion::where('solicitud_id', $solicitud->id)
            ->where('perfil_proveedor_id', $perfilId)
            ->first();

        if ($participacion === null || $participacion->estado !== EstadoParticipacion::Aceptada) {
            abort(409, 'Solo se cotiza una participación aceptada y vigente');
        }

        if ($participacion->aceptada_en !== null) {
            $limite = $participacion->aceptada_en->copy()->utc()->addHours(VencimientosService::PLAZO_COTIZAR_HORAS);
            if (now()->utc()->gte($limite)) {
                $participacion->estado = EstadoParticipacion::Vencida->value;
                $participacion->save();
                abort(409, 'El plazo de 24 horas ya venció');
            }
        }

        $existente = Cotizacion::where('solicitud_id', $solicitud->id)
            ->where('perfil_proveedor_id', $perfilId)
            ->exists();
        if ($existente) {
            abort(409, 'Ya hay una cotización de este perfil');
        }

        $cotizacion = DB::transaction(function () use ($solicitud, $perfilId, $participacion, $datos) {
            $cotizacion = Cotizacion::create([
                'solicitud_id' => $solicitud->id,
                'perfil_proveedor_id' => $perfilId,
                'participacion_id' => $participacion->id,
                'descripcion' => trim((string) $datos['descripcion']),
                'costo_mxn' => $datos['costo_mxn'],
                'condiciones' => trim((string) $datos['condiciones']),
                'plazo_inicio_horas' => (int) ($datos['plazo_inicio_horas'] ?? 24),
                'modalidad' => $datos['modalidad'] ?? ModalidadServicio::EnSitio->value,
                'estado' => EstadoCotizacion::Enviada->value,
                'creado_en' => now(),
            ]);

            $participacion->estado = EstadoParticipacion::Cotizada->value;
            $participacion->save();

            return $cotizacion;
        });

        $this->reportes->registrarReporte(
            accion: "cotizacion:{$cotizacion->id}",
            metrica: 'enviar',
            valor: (string) $cotizacion->costo_mxn,
            perfilProveedorId: $perfilId,
        );

        $this->avisos->avisarCotizacion($solicitud, $perfilId);

        return $this->formatearCotizacion($cotizacion, $solicitud);
    }

    public function listarCotizaciones(Usuario $usuario, string $solicitudId): array
    {
        $this->vencimientos->vencerAceptadas();
        $solicitud = Solicitud::find($solicitudId);

        if ($solicitud === null) {
            abort(404, 'No existe esa solicitud');
        }

        if ($usuario->tipo_cuenta === TipoCuenta::Cliente) {
            if ($solicitud->perfil_cliente_id !== $usuario->perfil_cliente_id) {
                abort(404, 'No existe esa solicitud');
            }
            $filas = Cotizacion::where('solicitud_id', $solicitud->id)->get();
        } else {
            $perfilId = PerfilesHelper::exigirProveedor($usuario);
            $filas = Cotizacion::where('solicitud_id', $solicitud->id)
                ->where('perfil_proveedor_id', $perfilId)
                ->get();
        }

        $filas = $filas->sortByDesc(fn (Cotizacion $c) => [
            $c->creado_en !== null ? 1 : 0,
            $c->creado_en?->format('Y-m-d H:i:s.u') ?? '',
        ])->values();

        $ocultarCosto = PerfilesHelper::esLadoCampo($usuario);
        $salida = [];
        foreach ($filas as $item) {
            $formateada = $this->formatearCotizacion($item, $solicitud);
            if ($ocultarCosto) {
                $formateada['costo_mxn'] = null;
            }
            $salida[] = $formateada;
        }

        return $salida;
    }

    public function rechazarCotizacion(Usuario $usuario, string $cotizacionId): array
    {
        PerfilesHelper::exigirCliente($usuario);
        $cotizacion = Cotizacion::with('solicitud')->find($cotizacionId);
        $solicitud = $cotizacion?->solicitud;

        if ($cotizacion === null || $solicitud === null || $solicitud->perfil_cliente_id !== $usuario->perfil_cliente_id) {
            abort(404, 'No existe esa cotización');
        }
        if ($solicitud->estado !== EstadoSolicitud::Abierta || $cotizacion->estado !== EstadoCotizacion::Enviada) {
            abort(409, 'Esa cotización ya no se puede rechazar');
        }

        $cotizacion->estado = EstadoCotizacion::Rechazada->value;
        $cotizacion->save();

        return $this->formatearCotizacion($cotizacion, $solicitud);
    }

    public function elegirCotizacion(Usuario $usuario, string $cotizacionId): Servicio
    {
        $this->vencimientos->vencerAceptadas();
        PerfilesHelper::exigirCliente($usuario);

        $cotizacion = Cotizacion::with('solicitud')->find($cotizacionId);
        $solicitud = $cotizacion?->solicitud;

        if ($cotizacion === null || $solicitud === null || $solicitud->perfil_cliente_id !== $usuario->perfil_cliente_id) {
            abort(404, 'No existe esa cotización');
        }
        if ($solicitud->estado !== EstadoSolicitud::Abierta) {
            abort(409, 'La solicitud ya no está abierta');
        }
        if ($cotizacion->estado !== EstadoCotizacion::Enviada) {
            abort(409, 'Solo se elige una cotización enviada');
        }

        $servicioExistente = Servicio::where('solicitud_id', $solicitud->id)->exists();
        if ($servicioExistente) {
            abort(409, 'Ya hay un servicio para esta solicitud');
        }

        return DB::transaction(function () use ($cotizacion, $solicitud) {
            $cotizacion->estado = EstadoCotizacion::Aceptada->value;
            $cotizacion->save();

            $solicitud->estado = EstadoSolicitud::Asignada->value;
            $solicitud->save();

            Cotizacion::where('solicitud_id', $solicitud->id)
                ->where('id', '!=', $cotizacion->id)
                ->where('estado', EstadoCotizacion::Enviada->value)
                ->update(['estado' => EstadoCotizacion::Descartada->value]);

            Participacion::where('solicitud_id', $solicitud->id)
                ->whereIn('estado', [EstadoParticipacion::Pendiente->value, EstadoParticipacion::Aceptada->value])
                ->update(['estado' => EstadoParticipacion::Retirada->value]);

            $campo = Usuario::where('perfil_proveedor_id', $cotizacion->perfil_proveedor_id)
                ->where('tipo_cuenta', TipoCuenta::Negocio->value)
                ->whereNull('baja_procesada_en')
                ->first();

            return Servicio::create([
                'solicitud_id' => $solicitud->id,
                'cotizacion_id' => $cotizacion->id,
                'perfil_proveedor_id' => $cotizacion->perfil_proveedor_id,
                'tecnico_usuario_id' => $campo?->id,
                'estado' => EstadoServicio::Pendiente->value,
                'creado_en' => now(),
            ]);
        });
    }

    private function formatearCotizacion(Cotizacion $cotizacion, ?Solicitud $solicitud = null): array
    {
        $ficha = [];
        if ($solicitud !== null) {
            $ficha = $this->confianza->fichaOferente(
                $cotizacion->perfil_proveedor_id,
                $solicitud->perfil_cliente_id,
                $solicitud,
            );
        }

        $perfil = PerfilProveedor::find($cotizacion->perfil_proveedor_id);
        $nombre = $ficha['proveedor'] ?? ($perfil && trim($perfil->nombre_comercial) !== '' ? trim($perfil->nombre_comercial) : 'Proveedor');

        return [
            'id' => $cotizacion->id,
            'solicitud_id' => $cotizacion->solicitud_id,
            'perfil_proveedor_id' => $cotizacion->perfil_proveedor_id,
            'participacion_id' => $cotizacion->participacion_id,
            'descripcion' => $cotizacion->descripcion,
            'costo_mxn' => $cotizacion->costo_mxn !== null ? (string) $cotizacion->costo_mxn : null,
            'condiciones' => $cotizacion->condiciones,
            'plazo_inicio_horas' => $cotizacion->plazo_inicio_horas ?? 24,
            'modalidad' => $cotizacion->modalidad?->value ?? ($cotizacion->modalidad ?? ModalidadServicio::EnSitio->value),
            'estado' => $cotizacion->estado?->value ?? $cotizacion->estado,
            'creado_en' => $cotizacion->creado_en?->toJSON(),
            'proveedor' => $nombre ?: 'Proveedor',
            'categorias' => $ficha['categorias'] ?? [],
            'intenciones' => $ficha['intenciones'] ?? [],
            'cobertura_etiquetas' => $ficha['cobertura_etiquetas'] ?? [],
            'promedio_manual' => $ficha['promedio_manual'] ?? null,
            'n_calificaciones_manuales' => $ficha['n_calificaciones_manuales'] ?? 0,
            'servicios_cerrados_con_cliente' => $ficha['servicios_cerrados_con_cliente'] ?? 0,
            'dirigida' => (bool) ($ficha['dirigida'] ?? false),
        ];
    }
}
