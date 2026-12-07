<?php

namespace App\Services\Tableros;

use App\Models\Reporte;
use App\Models\Servicio;
use App\Models\Solicitud;
use Illuminate\Support\Str;

class IngresosService
{
    public function consultarIngresos(): array
    {
        $reportes = Reporte::where('accion', 'like', 'cierre_servicio:%')->get();
        $servicios = Servicio::all()->keyBy('id');
        $titulos = Solicitud::pluck('titulo', 'id');

        $porServicio = [];
        foreach ($reportes as $fila) {
            $partes = explode(':', (string) $fila->accion, 2);
            if (count($partes) < 2) {
                continue;
            }
            $sid = $partes[1];
            $porServicio[$sid][$fila->metrica] = $fila->valor;
        }

        $items = [];
        $total = 0.0;
        $base = 0.0;

        foreach ($porServicio as $sid => $metricas) {
            if (! Str::isUuid($sid)) {
                continue;
            }
            $servicio = $servicios->get($sid);
            $comision = round((float) ($metricas['comision_mxn'] ?? '0'), 2);
            $costo = round((float) ($metricas['costo_mxn'] ?? '0'), 2);
            $pct = round((float) ($metricas['comision_pct'] ?? '0'), 2);

            $cotizacionId = null;
            if (isset($metricas['cotizacion_id'])) {
                $cotizacionId = Str::isUuid($metricas['cotizacion_id'])
                    ? $metricas['cotizacion_id']
                    : $servicio?->cotizacion_id;
            }

            $total += $comision;
            $base += $costo;

            $items[] = [
                'servicio_id' => $sid,
                'solicitud_id' => $servicio?->solicitud_id,
                'titulo' => $servicio !== null ? ($titulos[$servicio->solicitud_id] ?? null) : null,
                'cotizacion_id' => $cotizacionId,
                'perfil_proveedor_id' => $servicio?->perfil_proveedor_id,
                'costo_mxn' => $costo,
                'porcentaje' => $pct,
                'comision_mxn' => $comision,
                'cerrado_en' => null,
            ];
        }

        usort($items, fn (array $a, array $b) => strcmp($a['servicio_id'], $b['servicio_id']));

        return [
            'comision_total_mxn' => round($total, 2),
            'comision_base_mxn' => round($base, 2),
            'cierres' => count($items),
            'comisiones' => $items,
        ];
    }
}
