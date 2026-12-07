<?php

namespace App\Services\Tableros;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use Carbon\CarbonInterface;

class TableroInicioService
{
    public const VENTANA_DIAS = 30;

    public const ETIQUETAS_30 = ['1', '5', '10', '15', '20', '25', '30'];

    public function asegurarUtc(?CarbonInterface $fecha, CarbonInterface $respaldo): CarbonInterface
    {
        if ($fecha === null) {
            return $respaldo->copy()->utc();
        }

        return $fecha->copy()->utc();
    }

    public function comisionSimulada(float|int|string $costo): float
    {
        $valor = (float) $costo;
        if ($valor <= 1999.0) {
            $tasa = 0.05;
        } elseif ($valor <= 7999.0) {
            $tasa = 0.07;
        } elseif ($valor <= 24999.0) {
            $tasa = 0.08;
        } else {
            $tasa = 0.09;
        }

        return round($valor * $tasa, 2, PHP_ROUND_HALF_EVEN);
    }

    public function indiceEnVentana(CarbonInterface $momento, CarbonInterface $ahora): ?int
    {
        $diaFin = $ahora->copy()->utc()->startOfDay();
        $dia = $momento->copy()->utc()->startOfDay();
        $delta = (int) round(($diaFin->getTimestamp() - $dia->getTimestamp()) / 86400);

        if ($delta < 0 || $delta >= self::VENTANA_DIAS) {
            return null;
        }

        return self::VENTANA_DIAS - 1 - $delta;
    }

    private function dinero(float $valor): float
    {
        return round($valor, 2, PHP_ROUND_HALF_EVEN);
    }

    private function serieComision(float $total, float $base, int $cierres, array $serie): array
    {
        return [
            'total' => $this->dinero($total),
            'base' => $this->dinero($base),
            'cierres' => $cierres,
            'serie' => array_map(fn (float $punto) => $this->dinero($punto), $serie),
            'etiquetas' => self::ETIQUETAS_30,
        ];
    }

    private function serieAltas(array $serie, string $meta): array
    {
        return [
            'total' => array_sum($serie),
            'meta' => $meta,
            'serie' => array_values($serie),
            'etiquetas' => self::ETIQUETAS_30,
        ];
    }

    public function construirInicioAdmin(
        CarbonInterface $ahora,
        iterable $clientes,
        iterable $proveedores,
        iterable $solicitudes,
        iterable $participaciones,
        iterable $cotizaciones,
        iterable $servicios,
        iterable $historiales,
        iterable $calificaciones,
        iterable $sanciones,
        iterable $categorias,
        int $cuentasEnBaja,
    ): array {
        $limite24h = $ahora->copy()->subHours(24);
        $limite7d = $ahora->copy()->subDays(7);
        $limite30d = $ahora->copy()->subDays(30);

        $solicitudPorId = [];
        foreach ($solicitudes as $sol) {
            $solicitudPorId[$sol->id] = $sol;
        }
        $cotizacionPorId = [];
        foreach ($cotizaciones as $cot) {
            $cotizacionPorId[$cot->id] = $cot;
        }
        $historialPorServicio = [];
        foreach ($historiales as $hist) {
            $historialPorServicio[$hist->servicio_id] = $hist;
        }

        $nuevas24h = 0;
        $abiertas = [];
        foreach ($solicitudes as $sol) {
            if ($this->asegurarUtc($sol->creado_en, $ahora)->gte($limite24h)) {
                $nuevas24h++;
            }
            if ($sol->estado === EstadoSolicitud::Abierta) {
                $abiertas[] = $sol;
            }
        }

        $cotizacionesPorSolicitud = [];
        $aceptadas = 0;
        $rechazadasCot = 0;
        $totalCotizaciones = 0;
        foreach ($cotizaciones as $cot) {
            $totalCotizaciones++;
            $cotizacionesPorSolicitud[$cot->solicitud_id] = ($cotizacionesPorSolicitud[$cot->solicitud_id] ?? 0) + 1;
            if ($cot->estado === EstadoCotizacion::Aceptada) {
                $aceptadas++;
            } elseif ($cot->estado === EstadoCotizacion::Rechazada) {
                $rechazadasCot++;
            }
        }

        $conAlguna = count($cotizacionesPorSolicitud);
        $promedio = $conAlguna > 0 ? ($totalCotizaciones / $conAlguna) : 0.0;
        $umbral = (int) round($promedio);
        $sobrePromedio = 0;
        foreach ($cotizacionesPorSolicitud as $cantidad) {
            if ($cantidad > $umbral) {
                $sobrePromedio++;
            }
        }

        $porcentaje = null;
        if (count($abiertas) > 0) {
            $conCotizacion = 0;
            foreach ($abiertas as $sol) {
                if (($cotizacionesPorSolicitud[$sol->id] ?? 0) > 0) {
                    $conCotizacion++;
                }
            }
            $porcentaje = (int) round(100 * $conCotizacion / count($abiertas));
        }

        $rechazadas7d = 0;
        $hasta6 = 0;
        $entre6_12 = 0;
        $entre12_24 = 0;
        $vencidas = 0;
        $vencimientos = [];

        foreach ($participaciones as $part) {
            if ($part->estado === EstadoParticipacion::Rechazada) {
                $sol = $solicitudPorId[$part->solicitud_id] ?? null;
                if ($sol !== null && $this->asegurarUtc($sol->creado_en, $ahora)->gte($limite7d)) {
                    $rechazadas7d++;
                }
                continue;
            }
            if ($part->estado === EstadoParticipacion::Vencida) {
                $vencidas++;
                $vencimientos[$part->perfil_proveedor_id] = ($vencimientos[$part->perfil_proveedor_id] ?? 0) + 1;
                continue;
            }
            if ($part->estado !== EstadoParticipacion::Aceptada) {
                continue;
            }
            $aceptadaEn = $this->asegurarUtc($part->aceptada_en, $ahora);
            $restantes = ($aceptadaEn->copy()->addHours(24)->getTimestamp() - $ahora->getTimestamp()) / 3600.0;
            if ($restantes <= 6.0) {
                $hasta6++;
            } elseif ($restantes <= 12.0) {
                $entre6_12++;
            } else {
                $entre12_24++;
            }
        }

        $abiertasPorCategoria = [];
        foreach ($abiertas as $sol) {
            $abiertasPorCategoria[$sol->categoria_id] = ($abiertasPorCategoria[$sol->categoria_id] ?? 0) + 1;
        }

        $serieGlobal = array_fill(0, self::VENTANA_DIAS, 0.0);
        $baseGlobal = 0.0;
        $totalGlobal = 0.0;
        $cierresGlobal = 0;

        $seriesCat = [];
        $baseCat = [];
        $totalCat = [];
        $cierresCat = [];
        foreach ($categorias as $cat) {
            $seriesCat[$cat->id] = array_fill(0, self::VENTANA_DIAS, 0.0);
            $baseCat[$cat->id] = 0.0;
            $totalCat[$cat->id] = 0.0;
            $cierresCat[$cat->id] = 0;
        }

        foreach ($servicios as $srv) {
            if ($srv->estado !== EstadoServicio::Cerrado) {
                continue;
            }
            $cot = $cotizacionPorId[$srv->cotizacion_id] ?? null;
            if ($cot === null) {
                continue;
            }
            $hist = $historialPorServicio[$srv->id] ?? null;
            $momento = $this->asegurarUtc($hist !== null ? $hist->fecha : $srv->creado_en, $ahora);
            $idx = $this->indiceEnVentana($momento, $ahora);
            if ($idx === null) {
                continue;
            }
            $monto = $this->comisionSimulada($cot->costo_mxn);
            $costo = (float) $cot->costo_mxn;
            $serieGlobal[$idx] += $monto;
            $totalGlobal += $monto;
            $baseGlobal += $costo;
            $cierresGlobal++;

            $sol = $solicitudPorId[$srv->solicitud_id] ?? null;
            if ($sol === null || ! isset($seriesCat[$sol->categoria_id])) {
                continue;
            }
            $seriesCat[$sol->categoria_id][$idx] += $monto;
            $totalCat[$sol->categoria_id] += $monto;
            $baseCat[$sol->categoria_id] += $costo;
            $cierresCat[$sol->categoria_id]++;
        }

        $categoriasOut = [];
        foreach ($categorias as $cat) {
            $categoriasOut[] = [
                'nombre' => $cat->nombre,
                'solicitudes_abiertas' => $abiertasPorCategoria[$cat->id] ?? 0,
                'comision' => $this->serieComision(
                    $totalCat[$cat->id],
                    $baseCat[$cat->id],
                    $cierresCat[$cat->id],
                    $seriesCat[$cat->id],
                ),
            ];
        }
        usort($categoriasOut, fn (array $a, array $b) => [-$a['solicitudes_abiertas'], mb_strtolower($a['nombre'])] <=> [-$b['solicitudes_abiertas'], mb_strtolower($b['nombre'])]);

        $serieClientes = array_fill(0, self::VENTANA_DIAS, 0);
        $serieProveedores = array_fill(0, self::VENTANA_DIAS, 0);
        $clientesActivos = 0;
        $proveedoresActivos = 0;
        $bloqueados = 0;
        $enRiesgo = 0;

        foreach ($clientes as $perfil) {
            $idx = $this->indiceEnVentana($this->asegurarUtc($perfil->creado_en, $ahora), $ahora);
            if ($idx !== null) {
                $serieClientes[$idx]++;
            }
            if ($perfil->bloqueado) {
                $bloqueados++;
            } else {
                $clientesActivos++;
                if ((int) $perfil->conteo_marcas === 2) {
                    $enRiesgo++;
                }
            }
        }

        foreach ($proveedores as $perfil) {
            $idx = $this->indiceEnVentana($this->asegurarUtc($perfil->creado_en, $ahora), $ahora);
            if ($idx !== null) {
                $serieProveedores[$idx]++;
            }
            if ($perfil->bloqueado) {
                $bloqueados++;
            } else {
                $proveedoresActivos++;
                if ((int) $perfil->conteo_marcas === 2) {
                    $enRiesgo++;
                }
            }
        }

        $altasClientes = array_sum($serieClientes);
        $altasProveedores = array_sum($serieProveedores);
        $seriePerfiles = [];
        for ($i = 0; $i < self::VENTANA_DIAS; $i++) {
            $seriePerfiles[] = $serieClientes[$i] + $serieProveedores[$i];
        }

        $reincidentes = 0;
        foreach ($vencimientos as $conteo) {
            if ($conteo >= 2) {
                $reincidentes++;
            }
        }

        $marcas30d = 0;
        foreach ($sanciones as $san) {
            if ($this->asegurarUtc($san->creada_en, $ahora)->gte($limite30d)) {
                $marcas30d++;
            }
        }

        $manuales = [];
        $sinCalificar = 0;
        $menores2 = 0;
        $mayores45 = 0;
        foreach ($calificaciones as $cal) {
            $valor = (float) $cal->valor;
            if ($cal->es_automatica) {
                $sinCalificar++;
            } else {
                $manuales[] = $valor;
            }
            if ($valor < 2.0) {
                $menores2++;
            }
            if ($valor > 4.5) {
                $mayores45++;
            }
        }

        $promedioCalificacion = count($manuales) > 0
            ? round(array_sum($manuales) / count($manuales), 2)
            : null;

        return [
            'nuevas_24h' => $nuevas24h,
            'en_proceso' => count($abiertas),
            'rechazadas_7d' => $rechazadas7d,
            'porcentaje_con_cotizacion' => $porcentaje,
            'categorias' => $categoriasOut,
            'comision' => $this->serieComision($totalGlobal, $baseGlobal, $cierresGlobal, $serieGlobal),
            'cotizaciones_total' => $totalCotizaciones,
            'cotizaciones_aceptadas' => $aceptadas,
            'cotizaciones_rechazadas' => $rechazadasCot,
            'promedio_cotizaciones' => round($promedio, 2),
            'solicitudes_sobre_promedio' => $sobrePromedio,
            'plazos_hasta_6h' => $hasta6,
            'plazos_6_a_12h' => $entre6_12,
            'plazos_12_a_24h' => $entre12_24,
            'plazos_vencidas' => $vencidas,
            'clientes' => $clientesActivos,
            'proveedores' => $proveedoresActivos,
            'altas_30d' => $altasClientes + $altasProveedores,
            'en_baja' => $cuentasEnBaja,
            'crecimiento' => $this->serieAltas(
                $seriePerfiles,
                "{$altasClientes} clientes · {$altasProveedores} proveedores",
            ),
            'mix' => [
                [
                    'nombre' => 'Clientes',
                    'altas' => $altasClientes,
                    'crecimiento' => $this->serieAltas($serieClientes, 'Altas de clientes'),
                ],
                [
                    'nombre' => 'Proveedores',
                    'altas' => $altasProveedores,
                    'crecimiento' => $this->serieAltas($serieProveedores, 'Altas de proveedores'),
                ],
            ],
            'bloqueados' => $bloqueados,
            'en_riesgo' => $enRiesgo,
            'marcas_30d' => $marcas30d,
            'reincidentes_24h' => $reincidentes,
            'promedio_calificacion' => $promedioCalificacion,
            'sin_calificar' => $sinCalificar,
            'calificaciones_menores_2' => $menores2,
            'calificaciones_mayores_45' => $mayores45,
        ];
    }
}
