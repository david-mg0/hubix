<?php

namespace App\Services\Tableros;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Models\Calificacion;
use App\Models\CategoriaServicio;
use App\Models\Cotizacion;
use App\Models\HistorialServicio;
use App\Models\Participacion;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\PerfilProveedorCategoria;
use App\Models\PerfilProveedorRazon;
use App\Models\Sancion;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\Ubicacion;
use App\Models\Usuario;
use App\Services\Compartido\ClasificacionHelper;
use Carbon\CarbonInterface;

class TableroAdminService
{
    public function __construct(
        private readonly TableroInicioService $inicioService,
    ) {}

    public function obtenerTableroAdmin(?CarbonInterface $ahora = null): array
    {
        $instante = ($ahora ?? now())->copy()->utc();

        $clientes = PerfilCliente::all();
        $proveedores = PerfilProveedor::all();
        $usuarios = Usuario::all();
        $ubicaciones = Ubicacion::all();
        $categorias = CategoriaServicio::all();
        $relCat = PerfilProveedorCategoria::all();
        $solicitudes = Solicitud::all();
        $participaciones = Participacion::all();
        $cotizaciones = Cotizacion::all();
        $servicios = Servicio::all();
        $calificaciones = Calificacion::all();
        $sanciones = Sancion::all();
        $historiales = HistorialServicio::all();
        $relRazon = PerfilProveedorRazon::all();

        $usuarioPorCliente = [];
        $usuariosPorProveedor = [];
        $usuarioPorId = [];
        foreach ($usuarios as $u) {
            $usuarioPorId[$u->id] = $u;
            if ($u->perfil_cliente_id !== null) {
                $usuarioPorCliente[$u->perfil_cliente_id] = $u;
            }
            if ($u->perfil_proveedor_id !== null) {
                $usuariosPorProveedor[$u->perfil_proveedor_id][] = $u;
            }
        }

        $ubicacionCliente = [];
        $ubicacionProveedor = [];
        foreach ($ubicaciones as $ub) {
            if ($ub->perfil_cliente_id !== null) {
                $ubicacionCliente[$ub->perfil_cliente_id] = $ub;
            } elseif ($ub->perfil_proveedor_id !== null) {
                $ubicacionProveedor[$ub->perfil_proveedor_id] = $ub;
            }
        }

        $clientePorId = $clientes->keyBy('id');
        $proveedorPorId = $proveedores->keyBy('id');
        $categoriaPorId = $categorias->keyBy('id');
        $solicitudPorId = $solicitudes->keyBy('id');
        $cotizacionPorId = $cotizaciones->keyBy('id');

        $nombreCliente = function (PerfilCliente $c) use ($usuarioPorCliente): string {
            if ($c->nombre_comercial) {
                return $c->nombre_comercial;
            }
            $usu = $usuarioPorCliente[$c->id] ?? null;

            return $usu !== null ? $usu->nombre : 'Cliente';
        };

        // Participaciones e incumplimientos de 24 h
        $partPorSolicitud = [];
        $vencimientosPorProveedor = [];
        $participacionesEnPlazo = 0;
        $participacionesPorVencer6h = 0;
        $participacionesVencidasTotal = 0;

        foreach ($participaciones as $part) {
            $partPorSolicitud[$part->solicitud_id][] = $part;
            if ($part->estado === EstadoParticipacion::Vencida) {
                $participacionesVencidasTotal++;
                $vencimientosPorProveedor[$part->perfil_proveedor_id] = ($vencimientosPorProveedor[$part->perfil_proveedor_id] ?? 0) + 1;
            } elseif ($part->estado === EstadoParticipacion::Aceptada) {
                $participacionesEnPlazo++;
                $aceptadaEn = $this->inicioService->asegurarUtc($part->aceptada_en, $instante);
                $venceEn = $aceptadaEn->copy()->addHours(24);
                $restantesH = ($venceEn->getTimestamp() - $instante->getTimestamp()) / 3600.0;
                if ($restantesH <= 6.0) {
                    $participacionesPorVencer6h++;
                }
            }
        }

        // Cotizaciones por solicitud
        $cotEnviadasPorSolicitud = [];
        foreach ($cotizaciones as $cot) {
            if ($cot->estado === EstadoCotizacion::Enviada) {
                $cotEnviadasPorSolicitud[$cot->solicitud_id] = ($cotEnviadasPorSolicitud[$cot->solicitud_id] ?? 0) + 1;
            }
        }

        // Solicitudes abiertas
        $solicitudesAbiertas = $solicitudes->filter(fn (Solicitud $s) => $s->estado === EstadoSolicitud::Abierta);
        $solicitudesSinCotizacion = 0;
        $solicitudesRezagadas24h = 0;
        $solicitudesDirigidasAbiertas = 0;
        $solicitudesConCotizacionPorElegir = 0;
        $cotizacionesEnviadasActivas = 0;

        $solicitudesItems = [];
        $solicitudesAbiertasPorCategoria = [];

        foreach ($solicitudesAbiertas as $sol) {
            $solicitudesAbiertasPorCategoria[$sol->categoria_id] = ($solicitudesAbiertasPorCategoria[$sol->categoria_id] ?? 0) + 1;
            $enviadas = $cotEnviadasPorSolicitud[$sol->id] ?? 0;
            $cotizacionesEnviadasActivas += $enviadas;
            $creado = $this->inicioService->asegurarUtc($sol->creado_en, $instante);
            $diffSeg = $instante->getTimestamp() - $creado->getTimestamp();
            $horasAbierta = max(0, (int) floor($diffSeg / 3600));
            $rezagada = $enviadas === 0 && $diffSeg >= 24 * 3600;

            if ($enviadas === 0) {
                $solicitudesSinCotizacion++;
            } else {
                $solicitudesConCotizacionPorElegir++;
            }
            if ($rezagada) {
                $solicitudesRezagadas24h++;
            }
            if ($sol->dirigida_a_perfil_proveedor_id !== null) {
                $solicitudesDirigidasAbiertas++;
            }

            $parts = $partPorSolicitud[$sol->id] ?? [];
            $aceptadasSol = array_filter($parts, fn (Participacion $p) => $p->estado === EstadoParticipacion::Aceptada);
            $vencidasSol = count(array_filter($parts, fn (Participacion $p) => $p->estado === EstadoParticipacion::Vencida));

            $minRestante = null;
            foreach ($aceptadasSol as $p) {
                $aceptadaEn = $this->inicioService->asegurarUtc($p->aceptada_en, $instante);
                $restante = ($aceptadaEn->copy()->addHours(24)->getTimestamp() - $instante->getTimestamp()) / 3600.0;
                $restanteRed = round($restante, 1);
                if ($minRestante === null || $restanteRed < $minRestante) {
                    $minRestante = $restanteRed;
                }
            }

            $cli = $clientePorId->get($sol->perfil_cliente_id);
            $cat = $categoriaPorId->get($sol->categoria_id);
            $solicitudesItems[] = [
                'id' => $sol->id,
                'titulo' => $sol->titulo,
                'cliente' => $cli !== null ? $nombreCliente($cli) : 'Cliente',
                'categoria' => $cat !== null ? $cat->nombre : 'General',
                'es_dirigida' => $sol->dirigida_a_perfil_proveedor_id !== null,
                'aceptadas_en_plazo' => count($aceptadasSol),
                'vencidas' => $vencidasSol,
                'cotizaciones_enviadas' => $enviadas,
                'horas_abierta' => $horasAbierta,
                'rezagada_24h' => $rezagada,
                'horas_restantes_plazo_min' => $minRestante,
            ];
        }

        usort($solicitudesItems, function (array $a, array $b) {
            return [! $a['rezagada_24h'], $a['cotizaciones_enviadas'] > 0, -$a['horas_abierta']]
                <=> [! $b['rezagada_24h'], $b['cotizaciones_enviadas'] > 0, -$b['horas_abierta']];
        });

        // Servicios
        $serviciosSinTecnico = 0;
        $serviciosEnCurso = 0;
        $serviciosPendienteHistorial = 0;
        $serviciosCerrados = 0;
        $serviciosCancelados = 0;
        $serviciosActivosCount = 0;
        $serviciosItems = [];

        foreach ($servicios as $srv) {
            if ($srv->estado === EstadoServicio::Cerrado) {
                $serviciosCerrados++;
                continue;
            }
            if ($srv->estado === EstadoServicio::Cancelado) {
                $serviciosCancelados++;
                continue;
            }

            $serviciosActivosCount++;
            if ($srv->estado === EstadoServicio::Pendiente && $srv->tecnico_usuario_id === null) {
                $serviciosSinTecnico++;
            } elseif ($srv->estado === EstadoServicio::EnCurso) {
                $serviciosEnCurso++;
            } elseif ($srv->estado === EstadoServicio::PendienteHistorial) {
                $serviciosPendienteHistorial++;
            }

            $sol = $solicitudPorId->get($srv->solicitud_id);
            $prov = $proveedorPorId->get($srv->perfil_proveedor_id);
            $tec = $srv->tecnico_usuario_id ? $usuarioPorId[$srv->tecnico_usuario_id] ?? null : null;

            if ($srv->estado === EstadoServicio::Pendiente) {
                $requisito = $tec === null
                    ? 'Asignar técnico del perfil antes de iniciar (RN-007)'
                    : 'Listo para pasar a en curso';
            } elseif ($srv->estado === EstadoServicio::EnCurso) {
                $requisito = 'En atención; historial del cliente accesible y auditado (RN-010)';
            } else {
                $requisito = 'No cancelable; falta registrar historial para cerrar (RN-007/008)';
            }

            $cotizacion = $cotizacionPorId->get($srv->cotizacion_id);
            $plazo = $cotizacion?->plazo_inicio_horas;
            $creadoSrv = $srv->creado_en !== null ? $this->inicioService->asegurarUtc($srv->creado_en, $instante) : null;
            $vencidoInicio = $srv->estado === EstadoServicio::Pendiente
                && $creadoSrv !== null
                && $plazo !== null
                && $instante->gt($creadoSrv->copy()->addHours((int) $plazo));
            if ($vencidoInicio) {
                $requisito = 'Sin iniciar > ' . (int) $plazo . ' h';
            }

            $serviciosItems[] = [
                'id' => $srv->id,
                'solicitud_titulo' => $sol !== null ? $sol->titulo : 'Servicio',
                'proveedor' => $prov !== null ? $prov->nombre_comercial : 'Proveedor',
                'tecnico' => $tec !== null ? $tec->nombre : null,
                'estado' => $srv->estado->value,
                'requisito_avance' => $requisito,
                'creado_en' => $srv->creado_en?->toIso8601String(),
                'vencido_sin_iniciar' => $vencidoInicio,
            ];
        }

        $prioridadEstado = [
            EstadoServicio::PendienteHistorial->value => 0,
            EstadoServicio::Pendiente->value => 1,
            EstadoServicio::EnCurso->value => 2,
        ];
        usort($serviciosItems, function (array $a, array $b) use ($prioridadEstado) {
            return [$prioridadEstado[$a['estado']] ?? 9, $a['tecnico'] !== null ? 1 : 0]
                <=> [$prioridadEstado[$b['estado']] ?? 9, $b['tecnico'] !== null ? 1 : 0];
        });

        // Sanciones, bloqueos y vigilancia
        $ultimaMarcaCliente = [];
        $ultimaMarcaProveedor = [];
        $sancionesOrdenadas = $sanciones->sortBy(
            fn (Sancion $s) => $this->inicioService->asegurarUtc($s->creada_en, $instante)->getTimestamp()
        );
        foreach ($sancionesOrdenadas as $san) {
            if ($san->perfil_cliente_id !== null) {
                $ultimaMarcaCliente[$san->perfil_cliente_id] = $san;
            }
            if ($san->perfil_proveedor_id !== null) {
                $ultimaMarcaProveedor[$san->perfil_proveedor_id] = $san;
            }
        }

        $perfilesBloqueados = $clientes->where('bloqueado', true)->count() + $proveedores->where('bloqueado', true)->count();
        $perfilesEnRiesgo = $clientes->filter(fn ($c) => ! $c->bloqueado && (int) $c->conteo_marcas === 2)->count()
            + $proveedores->filter(fn ($p) => ! $p->bloqueado && (int) $p->conteo_marcas === 2)->count();

        $proveedoresReincidentes = 0;
        foreach ($vencimientosPorProveedor as $conteo) {
            if ($conteo >= 2) {
                $proveedoresReincidentes++;
            }
        }

        $vigilancia = [];
        foreach ($clientes as $c) {
            if ($c->bloqueado || (int) $c->conteo_marcas > 0) {
                if ($c->bloqueado) {
                    $motivo = 'Bloqueado (3 marcas): requiere revisión de Nexora para desbloquear';
                } elseif ((int) $c->conteo_marcas === 2) {
                    $motivo = 'En riesgo (2/3 marcas): la siguiente marca bloquea la cuenta';
                } else {
                    $motivo = 'Con antecedente (1/3 marcas)';
                }
                $vigilancia[] = array_merge([
                    'perfil_id' => $c->id,
                    'nombre' => $nombreCliente($c),
                    'tipo_perfil' => "Cliente ({$c->tipo->value})",
                    'conteo_marcas' => (int) $c->conteo_marcas,
                    'bloqueado' => (bool) $c->bloqueado,
                    'vencimientos_24h' => 0,
                ], $this->ultimaMarcaTablero($ultimaMarcaCliente[$c->id] ?? null), [
                    'motivo_atencion' => $motivo,
                ]);
            }
        }

        foreach ($proveedores as $p) {
            $vencP = $vencimientosPorProveedor[$p->id] ?? 0;
            if ($p->bloqueado || (int) $p->conteo_marcas > 0 || $vencP > 0) {
                if ($p->bloqueado) {
                    $motivo = 'Bloqueado (3 marcas): cotizaciones descartadas; espera revisión';
                } elseif ((int) $p->conteo_marcas === 2) {
                    $motivo = 'En riesgo (2/3 marcas): la siguiente marca bloquea a sus usuarios';
                } elseif ($vencP >= 2) {
                    $motivo = "Reiteración de vencimientos 24 h ({$vencP}): candidato a sanción (RN-006)";
                } elseif ((int) $p->conteo_marcas === 1) {
                    $motivo = 'Con antecedente (1/3 marcas)';
                } else {
                    $motivo = 'Primer vencimiento de 24 h sin cotizar (no bloquea)';
                }
                $vigilancia[] = array_merge([
                    'perfil_id' => $p->id,
                    'nombre' => $p->nombre_comercial,
                    'tipo_perfil' => "Proveedor ({$p->tipo->value})",
                    'conteo_marcas' => (int) $p->conteo_marcas,
                    'bloqueado' => (bool) $p->bloqueado,
                    'vencimientos_24h' => $vencP,
                ], $this->ultimaMarcaTablero($ultimaMarcaProveedor[$p->id] ?? null), [
                    'motivo_atencion' => $motivo,
                ]);
            }
        }

        usort($vigilancia, function (array $a, array $b) {
            return [! $a['bloqueado'], -$a['conteo_marcas'], -$a['vencimientos_24h']]
                <=> [! $b['bloqueado'], -$b['conteo_marcas'], -$b['vencimientos_24h']];
        });

        // Calificaciones
        $calificacionesTotales = $calificaciones->count();
        $calificacionesAutomaticas45 = $calificaciones->where('es_automatica', true)->count();
        $calificacionesManuales = $calificacionesTotales - $calificacionesAutomaticas45;
        $calificacionesBajas = $calificaciones->filter(fn (Calificacion $cal) => (float) $cal->valor <= 3.0)->count();
        $promedioCalificacion = null;
        if ($calificacionesManuales > 0) {
            $suma = $calificaciones->where('es_automatica', false)->sum(fn (Calificacion $cal) => (float) $cal->valor);
            $promedioCalificacion = round($suma / $calificacionesManuales, 2);
        }

        // Padrón y usuarios
        $clientesActivos = $clientes->where('bloqueado', false)->count();
        $proveedoresActivos = $proveedores->where('bloqueado', false)->count();
        $usuariosAdministrativos = $usuarios->filter(function (Usuario $u) {
            return in_array($u->tipo_cuenta, [TipoCuenta::Proveedor, TipoCuenta::Empresa, TipoCuenta::Negocio], true)
                && in_array($u->funcion, [FuncionProveedor::Administrativo, FuncionProveedor::AdministrativoCampo], true)
                && $u->baja_procesada_en === null;
        })->count();
        $usuariosTecnicos = $usuarios->filter(function (Usuario $u) {
            return in_array($u->tipo_cuenta, [TipoCuenta::Proveedor, TipoCuenta::Empresa], true)
                && $u->funcion === FuncionProveedor::Tecnico
                && $u->baja_procesada_en === null;
        })->count();
        $cuentasEnBaja = $usuarios->filter(fn (Usuario $u) => $u->baja_procesada_en !== null)->count();

        // Cobertura de categorías
        $proveedoresActivosPorCat = [];
        $categoriasPorProveedor = [];
        foreach ($relCat as $rel) {
            $prov = $proveedorPorId->get($rel->perfil_proveedor_id);
            $cat = $categoriaPorId->get($rel->categoria_id);
            if ($cat !== null) {
                $categoriasPorProveedor[$rel->perfil_proveedor_id][] = $cat->nombre;
            }
            if ($prov !== null && ! $prov->bloqueado) {
                $proveedoresActivosPorCat[$rel->categoria_id] = ($proveedoresActivosPorCat[$rel->categoria_id] ?? 0) + 1;
            }
        }

        $coberturaCategorias = [];
        foreach ($categorias as $cat) {
            $provAct = $proveedoresActivosPorCat[$cat->id] ?? 0;
            $solAb = $solicitudesAbiertasPorCategoria[$cat->id] ?? 0;
            $coberturaCategorias[] = [
                'id' => $cat->id,
                'nombre' => $cat->nombre,
                'proveedores_activos' => $provAct,
                'solicitudes_abiertas' => $solAb,
                'sin_cobertura' => $provAct === 0,
            ];
        }
        usort($coberturaCategorias, function (array $a, array $b) {
            return [! $a['sin_cobertura'], -$a['solicitudes_abiertas'], mb_strtolower($a['nombre'])]
                <=> [! $b['sin_cobertura'], -$b['solicitudes_abiertas'], mb_strtolower($b['nombre'])];
        });

        // Cobertura de pares (intención + razón)
        $proveedoresActivosPorPar = [];
        foreach ($relRazon as $fila) {
            $prov = $proveedorPorId->get($fila->perfil_proveedor_id);
            if ($prov === null || $prov->bloqueado) {
                continue;
            }
            $clave = $fila->intencion . '|' . $fila->razon;
            $proveedoresActivosPorPar[$clave] = [
                'intencion' => $fila->intencion,
                'codigo' => $fila->razon,
                'conteo' => ($proveedoresActivosPorPar[$clave]['conteo'] ?? 0) + 1,
            ];
        }

        $solicitudesAbiertasPorPar = [];
        foreach ($solicitudesAbiertas as $sol) {
            $codigo = trim((string) ($sol->sintoma ?? ''));
            if ($codigo === '') {
                continue;
            }
            $intencion = trim((string) ($sol->intencion ?: 'arreglar'));
            $clave = $intencion . '|' . $codigo;
            $solicitudesAbiertasPorPar[$clave] = [
                'intencion' => $intencion,
                'codigo' => $codigo,
                'conteo' => ($solicitudesAbiertasPorPar[$clave]['conteo'] ?? 0) + 1,
            ];
        }

        $paresVistos = array_unique(array_merge(array_keys($proveedoresActivosPorPar), array_keys($solicitudesAbiertasPorPar)));
        $coberturaPares = [];
        foreach ($paresVistos as $clave) {
            $intencion = $proveedoresActivosPorPar[$clave]['intencion'] ?? $solicitudesAbiertasPorPar[$clave]['intencion'];
            $codigo = $proveedoresActivosPorPar[$clave]['codigo'] ?? $solicitudesAbiertasPorPar[$clave]['codigo'];
            $provAct = $proveedoresActivosPorPar[$clave]['conteo'] ?? 0;
            $solAb = $solicitudesAbiertasPorPar[$clave]['conteo'] ?? 0;
            $etInt = ClasificacionHelper::etiquetaIntencion($intencion) ?? $intencion;
            $etRaz = ClasificacionHelper::etiquetaRazon($intencion, $codigo) ?? $codigo;
            $coberturaPares[] = [
                'intencion' => $intencion,
                'codigo' => $codigo,
                'etiqueta' => "{$etInt} · {$etRaz}",
                'proveedores_activos' => $provAct,
                'solicitudes_abiertas' => $solAb,
                'sin_cobertura' => $solAb > 0 && $provAct === 0,
            ];
        }
        usort($coberturaPares, function (array $a, array $b) {
            return [! $a['sin_cobertura'], -$a['solicitudes_abiertas'], mb_strtolower($a['etiqueta'])]
                <=> [! $b['sin_cobertura'], -$b['solicitudes_abiertas'], mb_strtolower($b['etiqueta'])];
        });

        // Padrón reciente
        $padron = [];
        foreach ($clientes as $c) {
            $ub = $ubicacionCliente[$c->id] ?? null;
            $usu = $usuarioPorCliente[$c->id] ?? null;
            $ciudadEstado = $ub !== null ? "{$ub->ciudad}, {$ub->estado}" : 'Sin ubicación';
            $detalle = $usu !== null ? $usu->correo : '1 cuenta solicitante';
            $padron[] = [
                'perfil_id' => $c->id,
                'nombre' => $nombreCliente($c),
                'rol' => 'Cliente',
                'subtipo' => $c->tipo->value,
                'ubicacion' => $ciudadEstado,
                'detalle' => $detalle,
                'bloqueado' => (bool) $c->bloqueado,
                'creado_en' => $c->creado_en?->toIso8601String(),
                '_orden_ts' => $this->inicioService->asegurarUtc($c->creado_en, $instante)->getTimestamp(),
            ];
        }

        foreach ($proveedores as $p) {
            $ub = $ubicacionProveedor[$p->id] ?? null;
            $usus = $usuariosPorProveedor[$p->id] ?? [];
            $nAdmin = count(array_filter($usus, fn (Usuario $u) => $u->funcion === FuncionProveedor::Administrativo));
            $nTec = count(array_filter($usus, fn (Usuario $u) => $u->funcion === FuncionProveedor::Tecnico));
            $cats = $categoriasPorProveedor[$p->id] ?? [];
            $ciudadEstado = $ub !== null ? "{$ub->ciudad}, {$ub->estado}" : 'Sin ubicación';
            $resumenCats = implode(', ', array_slice($cats, 0, 2)) . (count($cats) > 2 ? ' (+' . (count($cats) - 2) . ')' : '');
            $detalle = "{$nAdmin} admin · {$nTec} téc" . ($resumenCats !== '' ? " · {$resumenCats}" : '');
            $padron[] = [
                'perfil_id' => $p->id,
                'nombre' => $p->nombre_comercial,
                'rol' => 'Proveedor',
                'subtipo' => $p->tipo->value,
                'ubicacion' => $ciudadEstado,
                'detalle' => $detalle,
                'bloqueado' => (bool) $p->bloqueado,
                'creado_en' => $p->creado_en?->toIso8601String(),
                '_orden_ts' => $this->inicioService->asegurarUtc($p->creado_en, $instante)->getTimestamp(),
            ];
        }

        usort($padron, fn (array $a, array $b) => $b['_orden_ts'] <=> $a['_orden_ts']);
        $padronReciente = array_map(function (array $item) {
            unset($item['_orden_ts']);

            return $item;
        }, array_slice($padron, 0, 8));

        return [
            'kpis' => [
                'solicitudes_abiertas' => $solicitudesAbiertas->count(),
                'solicitudes_sin_cotizacion' => $solicitudesSinCotizacion,
                'solicitudes_rezagadas_24h' => $solicitudesRezagadas24h,
                'solicitudes_dirigidas_abiertas' => $solicitudesDirigidasAbiertas,
                'solicitudes_con_cotizacion_por_elegir' => $solicitudesConCotizacionPorElegir,
                'participaciones_en_plazo' => $participacionesEnPlazo,
                'participaciones_por_vencer_6h' => $participacionesPorVencer6h,
                'participaciones_vencidas_total' => $participacionesVencidasTotal,
                'cotizaciones_enviadas_activas' => $cotizacionesEnviadasActivas,
                'servicios_activos' => $serviciosActivosCount,
                'servicios_sin_tecnico' => $serviciosSinTecnico,
                'servicios_en_curso' => $serviciosEnCurso,
                'servicios_pendiente_historial' => $serviciosPendienteHistorial,
                'servicios_cerrados' => $serviciosCerrados,
                'servicios_cancelados' => $serviciosCancelados,
                'perfiles_bloqueados' => $perfilesBloqueados,
                'perfiles_en_riesgo' => $perfilesEnRiesgo,
                'proveedores_reincidentes_vencimiento' => $proveedoresReincidentes,
                'marcas_totales' => $sanciones->count(),
                'promedio_calificacion' => $promedioCalificacion,
                'calificaciones_totales' => $calificacionesTotales,
                'calificaciones_manuales' => $calificacionesManuales,
                'calificaciones_automaticas_45' => $calificacionesAutomaticas45,
                'calificaciones_bajas' => $calificacionesBajas,
                'clientes_activos' => $clientesActivos,
                'proveedores_activos' => $proveedoresActivos,
                'usuarios_administrativos' => $usuariosAdministrativos,
                'usuarios_tecnicos' => $usuariosTecnicos,
                'cuentas_en_baja' => $cuentasEnBaja,
            ],
            'vigilancia' => array_slice($vigilancia, 0, 8),
            'solicitudes_atencion' => array_slice($solicitudesItems, 0, 8),
            'servicios_activos' => array_slice($serviciosItems, 0, 8),
            'cobertura_categorias' => $coberturaCategorias,
            'cobertura_pares' => $coberturaPares,
            'padron_reciente' => $padronReciente,
            'inicio' => $this->inicioService->construirInicioAdmin(
                ahora: $instante,
                clientes: $clientes,
                proveedores: $proveedores,
                solicitudes: $solicitudes,
                participaciones: $participaciones,
                cotizaciones: $cotizaciones,
                servicios: $servicios,
                historiales: $historiales,
                calificaciones: $calificaciones,
                sanciones: $sanciones,
                categorias: $categorias,
                cuentasEnBaja: $cuentasEnBaja,
            ),
        ];
    }

    private function ultimaMarcaTablero(?Sancion $marca): array
    {
        if ($marca === null) {
            return [
                'ultima_codigo' => null,
                'ultima_etiqueta' => null,
                'ultima_descripcion' => null,
            ];
        }

        return [
            'ultima_codigo' => $marca->codigo->value,
            'ultima_etiqueta' => $marca->codigo->etiqueta(),
            'ultima_descripcion' => $marca->descripcion,
        ];
    }
}
