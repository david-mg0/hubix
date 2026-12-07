<?php

namespace App\Services\Tableros;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoReclamacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\LadoCalificacion;
use App\Models\Calificacion;
use App\Models\Cotizacion;
use App\Models\Participacion;
use App\Models\PerfilProveedor;
use App\Models\Reclamacion;
use App\Models\Sancion;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Services\Compartido\ClasificacionHelper;
use App\Services\Compartido\ConfianzaService;
use App\Services\Mercado\SolicitudesService;
use App\Services\Mercado\VencimientosService;

class TableroProveedorService
{
    public function __construct(
        private readonly VencimientosService $vencimientos,
        private readonly SolicitudesService $solicitudesService,
        private readonly ConfianzaService $confianza,
        private readonly TableroInicioService $inicioService,
    ) {}

    public function obtenerTableroProveedor(Usuario $usuario, string $perfilProveedorId): array
    {
        $this->vencimientos->vencerAceptadas();
        $ahora = now()->utc();

        $perfil = PerfilProveedor::find($perfilProveedorId);
        $bloqueado = $perfil !== null ? (bool) $perfil->bloqueado : false;
        $conteoMarcas = $perfil !== null ? (int) $perfil->conteo_marcas : 0;
        $enRiesgo = ! $bloqueado && $conteoMarcas === 2;

        $mercado = $this->solicitudesService->mercado($usuario);
        $mercadoVisible = count($mercado['solicitudes'] ?? []);
        $listaPorCotizar = $this->solicitudesService->porCotizar($usuario);

        $cuentaPorCotizar = 0;
        $cotizacionesEnEspera = 0;
        foreach ($listaPorCotizar as $item) {
            $estadoPart = $item->getAttribute('participacion_estado');
            if ($estadoPart === EstadoParticipacion::Aceptada->value) {
                $cuentaPorCotizar++;
            } elseif ($estadoPart === EstadoParticipacion::Cotizada->value) {
                $cotizacionesEnEspera++;
            }
        }

        $participaciones = Participacion::where('perfil_proveedor_id', $perfilProveedorId)->get();
        $participacionesRechazadas = 0;
        $participacionesVencidas = 0;
        $participacionesRetiradas = 0;
        $participacionesAceptadasAbiertas = 0;
        $participacionesEnPlazo = 0;
        $participacionesPorVencer6h = 0;

        foreach ($participaciones as $part) {
            if ($part->estado === EstadoParticipacion::Rechazada) {
                $participacionesRechazadas++;
            } elseif ($part->estado === EstadoParticipacion::Vencida) {
                $participacionesVencidas++;
            } elseif ($part->estado === EstadoParticipacion::Retirada) {
                $participacionesRetiradas++;
            } elseif ($part->estado === EstadoParticipacion::Aceptada) {
                $participacionesAceptadasAbiertas++;
                $participacionesEnPlazo++;
                $aceptadaEn = $this->inicioService->asegurarUtc($part->aceptada_en, $ahora);
                $restantesH = ($aceptadaEn->copy()->addHours(24)->getTimestamp() - $ahora->getTimestamp()) / 3600.0;
                if ($restantesH <= 6.0) {
                    $participacionesPorVencer6h++;
                }
            }
        }
        $vencimientos24h = $participacionesVencidas;

        $cotizaciones = Cotizacion::with('solicitud')
            ->where('perfil_proveedor_id', $perfilProveedorId)
            ->get();
        $cotizacionesEnviadasActivas = 0;
        $cotizacionesAceptadas = 0;
        $cotizacionesRechazadas = 0;
        $cotizacionesDescartadas = 0;
        foreach ($cotizaciones as $cot) {
            if ($cot->estado === EstadoCotizacion::Enviada) {
                if ($cot->solicitud !== null && $cot->solicitud->estado === EstadoSolicitud::Abierta) {
                    $cotizacionesEnviadasActivas++;
                }
            } elseif ($cot->estado === EstadoCotizacion::Aceptada) {
                $cotizacionesAceptadas++;
            } elseif ($cot->estado === EstadoCotizacion::Rechazada) {
                $cotizacionesRechazadas++;
            } elseif ($cot->estado === EstadoCotizacion::Descartada) {
                $cotizacionesDescartadas++;
            }
        }

        $servicios = Servicio::where('perfil_proveedor_id', $perfilProveedorId)->get();
        $servicioIds = $servicios->pluck('id')->all();
        $serviciosSinTecnico = 0;
        $serviciosEnCurso = 0;
        $serviciosPendienteHistorial = 0;
        $serviciosCerrados = 0;
        $serviciosCancelados = 0;
        $serviciosActivos = 0;

        foreach ($servicios as $srv) {
            if ($srv->estado === EstadoServicio::Cerrado) {
                $serviciosCerrados++;
            } elseif ($srv->estado === EstadoServicio::Cancelado) {
                $serviciosCancelados++;
            } else {
                $serviciosActivos++;
                if ($srv->estado === EstadoServicio::EnCurso) {
                    $serviciosEnCurso++;
                } elseif ($srv->estado === EstadoServicio::PendienteHistorial) {
                    $serviciosPendienteHistorial++;
                } elseif ($srv->estado === EstadoServicio::Pendiente && $srv->tecnico_usuario_id === null) {
                    $serviciosSinTecnico++;
                }
            }
        }

        $calificaciones = $servicioIds !== []
            ? Calificacion::whereIn('servicio_id', $servicioIds)
                ->where('lado', LadoCalificacion::Cliente->value)
                ->get()
            : collect();
        $calificacionesTotales = $calificaciones->count();
        $calificacionesManuales = $calificaciones->where('es_automatica', false)->count();
        $calificacionesAutomaticas45 = $calificaciones->filter(
            fn (Calificacion $c) => $c->es_automatica && (float) $c->valor >= 4.5
        )->count();
        $calificacionesBajas = $calificaciones->filter(fn (Calificacion $c) => (float) $c->valor < 2.0)->count();
        $promedioCalificacion = null;
        if ($calificacionesManuales > 0) {
            $suma = $calificaciones->where('es_automatica', false)->sum(fn (Calificacion $c) => (float) $c->valor);
            $promedioCalificacion = round($suma / $calificacionesManuales, 2);
        }

        $reclamaciones = $servicioIds !== []
            ? Reclamacion::whereIn('servicio_id', $servicioIds)->get()
            : collect();
        $reclamacionesAbiertas = $reclamaciones->filter(fn (Reclamacion $r) => $r->estado === EstadoReclamacion::Abierta)->count();
        $reclamacionesTotales = $reclamaciones->count();

        $marcasTotales = Sancion::where('perfil_proveedor_id', $perfilProveedorId)->count();

        $paresAtiende = [];
        foreach ($this->confianza->paresRazonDelProveedor($perfilProveedorId) as [$intencion, $razon]) {
            $paresAtiende[$intencion . '|' . $razon] = ['intencion' => $intencion, 'codigo' => $razon];
        }

        $solicitudesAbiertas = Solicitud::where('estado', EstadoSolicitud::Abierta->value)->get();
        $propiasEnCurso = [];
        foreach ($participaciones as $p) {
            if (! in_array($p->estado, [EstadoParticipacion::Pendiente, EstadoParticipacion::Rechazada], true)) {
                $propiasEnCurso[$p->solicitud_id] = true;
            }
        }

        $demandaPorPar = [];
        foreach ($solicitudesAbiertas as $sol) {
            if (isset($propiasEnCurso[$sol->id])) {
                continue;
            }
            $codigo = trim((string) ($sol->sintoma ?? ''));
            if ($codigo === '') {
                continue;
            }
            $intencion = trim((string) ($sol->intencion ?: 'arreglar'));
            $dirigidaAqui = $sol->dirigida_a_perfil_proveedor_id === $perfilProveedorId;
            if ($sol->dirigida_a_perfil_proveedor_id !== null && ! $dirigidaAqui) {
                continue;
            }
            if (! $dirigidaAqui && ! $this->confianza->proveedorCubreSolicitud($perfilProveedorId, $sol)) {
                continue;
            }
            $clave = $intencion . '|' . $codigo;
            $demandaPorPar[$clave] = [
                'intencion' => $intencion,
                'codigo' => $codigo,
                'conteo' => ($demandaPorPar[$clave]['conteo'] ?? 0) + 1,
            ];
        }

        $paresVistos = array_unique(array_merge(array_keys($paresAtiende), array_keys($demandaPorPar)));
        $coberturaPares = [];
        foreach ($paresVistos as $clave) {
            $intencion = $paresAtiende[$clave]['intencion'] ?? $demandaPorPar[$clave]['intencion'];
            $codigo = $paresAtiende[$clave]['codigo'] ?? $demandaPorPar[$clave]['codigo'];
            $demanda = $demandaPorPar[$clave]['conteo'] ?? 0;
            $atiende = isset($paresAtiende[$clave]);
            $etInt = ClasificacionHelper::etiquetaIntencion($intencion) ?? $intencion;
            $etRaz = ClasificacionHelper::etiquetaRazon($intencion, $codigo) ?? $codigo;
            $coberturaPares[] = [
                'intencion' => $intencion,
                'codigo' => $codigo,
                'etiqueta' => "{$etInt} · {$etRaz}",
                'atiende' => $atiende,
                'demanda_abierta' => $demanda,
                'sin_atender' => $demanda > 0 && ! $atiende,
            ];
        }
        usort($coberturaPares, function (array $a, array $b) {
            return [! $a['sin_atender'], -$a['demanda_abierta'], mb_strtolower($a['etiqueta'])]
                <=> [! $b['sin_atender'], -$b['demanda_abierta'], mb_strtolower($b['etiqueta'])];
        });

        return [
            'kpis' => [
                'mercado_visible' => $mercadoVisible,
                'pendientes_sin_cotizar' => $cuentaPorCotizar,
                'cotizaciones_en_espera' => $cotizacionesEnEspera,
                'participaciones_aceptadas_abiertas' => $participacionesAceptadasAbiertas,
                'participaciones_rechazadas' => $participacionesRechazadas,
                'participaciones_vencidas' => $participacionesVencidas,
                'participaciones_retiradas' => $participacionesRetiradas,
                'participaciones_en_plazo' => $participacionesEnPlazo,
                'participaciones_por_vencer_6h' => $participacionesPorVencer6h,
                'cotizaciones_enviadas_activas' => $cotizacionesEnviadasActivas,
                'cotizaciones_aceptadas' => $cotizacionesAceptadas,
                'cotizaciones_rechazadas' => $cotizacionesRechazadas,
                'cotizaciones_descartadas' => $cotizacionesDescartadas,
                'servicios_activos' => $serviciosActivos,
                'servicios_sin_tecnico' => $serviciosSinTecnico,
                'servicios_en_curso' => $serviciosEnCurso,
                'servicios_pendiente_historial' => $serviciosPendienteHistorial,
                'servicios_cerrados' => $serviciosCerrados,
                'servicios_cancelados' => $serviciosCancelados,
                'promedio_calificacion' => $promedioCalificacion,
                'calificaciones_totales' => $calificacionesTotales,
                'calificaciones_manuales' => $calificacionesManuales,
                'calificaciones_automaticas_45' => $calificacionesAutomaticas45,
                'calificaciones_bajas' => $calificacionesBajas,
                'reclamaciones_abiertas' => $reclamacionesAbiertas,
                'reclamaciones_totales' => $reclamacionesTotales,
                'marcas_totales' => $marcasTotales,
                'bloqueado' => $bloqueado,
                'en_riesgo' => $enRiesgo,
                'vencimientos_24h' => $vencimientos24h,
            ],
            'cobertura_pares' => $coberturaPares,
        ];
    }
}
