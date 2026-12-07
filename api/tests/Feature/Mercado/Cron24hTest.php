<?php

namespace Tests\Feature\Mercado;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoSolicitud;
use App\Models\Cotizacion;
use App\Models\Participacion;
use App\Models\Solicitud;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Cron24hTest extends TestCase
{
    use RefreshDatabase;
    use MercadoFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->desactivarGeocoding();
    }

    public function test_ciclo_vence_participacion_a_las_24h(): void
    {
        $cliente = $this->crearCliente();
        [$empresa] = $this->crearEmpresa();
        $categoria = $this->crearCategoria();

        $solicitudId = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Sin red',
            'descripcion' => 'Falla',
            'categoria_id' => $categoria->id,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
        ])->assertStatus(201)->json('id');

        $participacionId = $this->actingAs($empresa, 'sanctum')
            ->postJson("/api/v1/solicitudes/{$solicitudId}/aceptar")
            ->assertStatus(200)
            ->json('id');

        $participacion = Participacion::find($participacionId);
        $participacion->aceptada_en = now()->subHours(25);
        $participacion->save();

        $this->actingAs($empresa, 'sanctum')
            ->postJson('/api/v1/solicitudes/vencer')
            ->assertStatus(200)
            ->assertExactJson([
                'vencidas' => 1,
                'cotizaciones_descartadas' => 0,
            ]);

        $this->assertSame(EstadoParticipacion::Vencida, $participacion->fresh()->estado);
    }

    public function test_ciclo_no_vence_antes_de_24h(): void
    {
        $cliente = $this->crearCliente();
        [$empresa] = $this->crearEmpresa();
        $categoria = $this->crearCategoria();

        $solicitudId = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Sin red',
            'descripcion' => 'Falla',
            'categoria_id' => $categoria->id,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
        ])->assertStatus(201)->json('id');

        $participacionId = $this->actingAs($empresa, 'sanctum')
            ->postJson("/api/v1/solicitudes/{$solicitudId}/aceptar")
            ->assertStatus(200)
            ->json('id');

        $this->actingAs($empresa, 'sanctum')
            ->postJson('/api/v1/solicitudes/vencer')
            ->assertStatus(200)
            ->assertExactJson([
                'vencidas' => 0,
                'cotizaciones_descartadas' => 0,
            ]);

        $this->assertSame(EstadoParticipacion::Aceptada, Participacion::find($participacionId)->estado);
    }

    public function test_ciclo_descarta_cotizacion_si_solicitud_ya_no_abierta(): void
    {
        $cliente = $this->crearCliente();
        [$empresa] = $this->crearEmpresa();
        $categoria = $this->crearCategoria();

        $solicitudId = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Sin red',
            'descripcion' => 'Falla',
            'categoria_id' => $categoria->id,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
        ])->assertStatus(201)->json('id');

        $this->actingAs($empresa, 'sanctum')->postJson("/api/v1/solicitudes/{$solicitudId}/aceptar")->assertStatus(200);

        $cotizacionId = $this->actingAs($empresa, 'sanctum')->postJson("/api/v1/solicitudes/{$solicitudId}/cotizar", [
            'descripcion' => 'A',
            'costo_mxn' => 10,
            'condiciones' => 'ok',
        ])->assertStatus(201)->json('id');

        Solicitud::where('id', $solicitudId)->update(['estado' => EstadoSolicitud::Cancelada->value]);

        $this->actingAs($empresa, 'sanctum')
            ->postJson('/api/v1/solicitudes/vencer')
            ->assertStatus(200)
            ->assertExactJson([
                'vencidas' => 0,
                'cotizaciones_descartadas' => 1,
            ]);

        $this->assertSame(EstadoCotizacion::Descartada, Cotizacion::find($cotizacionId)->estado);
    }

    public function test_comando_artisan_nexora_vencer_imprime_json(): void
    {
        $this->artisan('nexora:vencer')
            ->expectsOutput('{"vencidas":0,"cotizaciones_descartadas":0}')
            ->assertExitCode(0);
    }
}
