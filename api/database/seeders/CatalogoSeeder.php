<?php

namespace Database\Seeders;

use App\Models\TarifaTramo;
use Illuminate\Database\Seeder;

class CatalogoSeeder extends Seeder
{
    public function run(): void
    {
        foreach (SeedSupport::CATEGORIAS_SERVICIO as $nombre) {
            SeedSupport::categoriaPorNombre($nombre);
        }

        foreach (SeedSupport::TRAMOS_COMISION as [$desde, $hasta, $porcentaje]) {
            $existente = TarifaTramo::where('costo_desde_mxn', $desde)->first();
            if ($existente === null) {
                TarifaTramo::create([
                    'costo_desde_mxn' => $desde,
                    'costo_hasta_mxn' => $hasta,
                    'porcentaje' => $porcentaje,
                    'actualizado_en' => now('UTC'),
                ]);
            }
        }
    }
}
