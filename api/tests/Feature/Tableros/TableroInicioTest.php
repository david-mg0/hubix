<?php

namespace Tests\Feature\Tableros;

use App\Services\Tableros\TableroInicioService;
use Carbon\Carbon;
use Tests\TestCase;

class TableroInicioTest extends TestCase
{
    public function test_comision_usa_la_escala_por_defecto(): void
    {
        $service = app(TableroInicioService::class);

        $this->assertSame(50.0, $service->comisionSimulada('1000'));
        $this->assertSame(99.95, $service->comisionSimulada('1999'));
        $this->assertSame(140.0, $service->comisionSimulada('2000'));
        $this->assertSame(559.93, $service->comisionSimulada('7999'));
        $this->assertSame(640.0, $service->comisionSimulada('8000'));
        $this->assertSame(1999.92, $service->comisionSimulada('24999'));
        $this->assertSame(2250.0, $service->comisionSimulada('25000'));
    }

    public function test_indice_cubre_hoy_y_excluye_el_dia_31(): void
    {
        $service = app(TableroInicioService::class);
        $ahora = Carbon::create(2026, 10, 27, 15, 0, 0, 'UTC');

        $this->assertSame(29, $service->indiceEnVentana($ahora->copy(), $ahora));
        $this->assertSame(0, $service->indiceEnVentana($ahora->copy()->subDays(29), $ahora));
        $this->assertNull($service->indiceEnVentana($ahora->copy()->subDays(30), $ahora));
        $this->assertNull($service->indiceEnVentana($ahora->copy()->addDay(), $ahora));
    }
}
