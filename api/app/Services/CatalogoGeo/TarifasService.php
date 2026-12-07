<?php

namespace App\Services\CatalogoGeo;

use App\Models\TarifaTramo;
use App\Services\Compartido\AuditoriaService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class TarifasService
{
    public const TRAMOS_DEFECTO = [
        ['0.00', '1999.00', '5.00'],
        ['2000.00', '7999.00', '7.00'],
        ['8000.00', '24999.00', '8.00'],
        ['25000.00', null, '9.00'],
    ];

    public function __construct(private readonly AuditoriaService $auditoria) {}

    public function listarTramos(): Collection
    {
        $filas = TarifaTramo::query()->orderBy('costo_desde_mxn')->get();
        if ($filas->isEmpty()) {
            return collect(self::TRAMOS_DEFECTO)->map(function (array $tramo): TarifaTramo {
                $fila = new TarifaTramo([
                    'costo_desde_mxn' => $tramo[0],
                    'costo_hasta_mxn' => $tramo[1],
                    'porcentaje' => $tramo[2],
                ]);
                $fila->id = Str::uuid()->toString();
                $fila->actualizado_en = null;

                return $fila;
            });
        }

        return $filas;
    }

    public function porcentajeComision(float|string $costoMxn): string
    {
        $costo = (float) $costoMxn;
        foreach ($this->listarTramos() as $tramo) {
            if ($costo < (float) $tramo->costo_desde_mxn) {
                continue;
            }
            if ($tramo->costo_hasta_mxn === null || $costo <= (float) $tramo->costo_hasta_mxn) {
                return number_format((float) $tramo->porcentaje, 2, '.', '');
            }
        }

        return self::TRAMOS_DEFECTO[count(self::TRAMOS_DEFECTO) - 1][2];
    }

    public function consultarTarifas(): Collection
    {
        return $this->listarTramos();
    }

    public function editarTramo(string $id, float|string $porcentaje, string $actorId): Collection
    {
        $fila = TarifaTramo::find($id);
        if ($fila === null) {
            abort(404, 'No existe ese tramo');
        }

        $fila->porcentaje = number_format((float) $porcentaje, 2, '.', '');
        $fila->actualizado_en = now();
        $fila->save();

        $this->auditoria->registrarEvento(
            $actorId,
            'edicion_tarifas',
            'tarifa_tramo',
            $fila->id,
            "porcentaje={$porcentaje}",
        );

        return $this->consultarTarifas();
    }
}
