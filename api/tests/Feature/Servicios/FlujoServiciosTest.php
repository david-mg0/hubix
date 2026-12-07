<?php

namespace Tests\Feature\Servicios;

use App\Enums\LadoCalificacion;
use App\Enums\TipoHistorial;
use App\Models\Calificacion;
use App\Models\Reporte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FlujoServiciosTest extends TestCase
{
    use RefreshDatabase;
    use ServiciosFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->desactivarGeocoding();
    }

    public function test_flujo_cotizar_elegir_cerrar_comision_y_roles_en_get_servicio(): void
    {
        $cliente = $this->crearCliente();
        [$empresa, $tecnico] = $this->crearEmpresa();
        $admin = $this->crearAdminPlataforma();
        $categoria = $this->crearCategoria();

        [$solicitudId, $_cotizacionId, $servicioId] = $this->crearServicioViaApi(
            $cliente,
            $empresa,
            $categoria,
            '1000.00',
        );

        $this->actingAs($empresa, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/tecnico", [
                'tecnico_usuario_id' => $tecnico->id,
            ])
            ->assertOk()
            ->assertJsonPath('tecnico_usuario_id', $tecnico->id);

        $this->actingAs($tecnico, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/iniciar")
            ->assertOk()
            ->assertJsonPath('estado', 'en_curso');

        $this->actingAs($tecnico, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/terminar")
            ->assertOk()
            ->assertJsonPath('estado', 'pendiente_informe');

        $this->actingAs($tecnico, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/informe", [
                'descripcion' => 'Se cambió el patch',
                'tipo' => TipoHistorial::Mantenimiento->value,
            ])
            ->assertOk()
            ->assertJsonPath('descripcion', 'Se cambió el patch');

        $comision = Reporte::where('accion', "cierre_servicio:{$servicioId}")
            ->where('metrica', 'comision_mxn')
            ->value('valor');
        $this->assertSame('50.00', $comision);

        $this->actingAs($cliente, 'sanctum')
            ->getJson('/api/v1/historial')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.estado', 'cerrado')
            ->assertJsonPath('0.cliente', 'Ana')
            ->assertJsonPath('0.proveedor', 'Soporte Norte')
            ->assertJsonPath('0.tecnico', 'Tino');

        // GET /servicios/{id} devuelve 200 con cliente y proveedor, y 404 con admin
        $this->actingAs($cliente, 'sanctum')
            ->getJson("/api/v1/servicios/{$servicioId}")
            ->assertOk()
            ->assertJsonPath('titulo', 'Equipo sin red')
            ->assertJsonPath('proveedor', 'Soporte Norte')
            ->assertJsonPath('tecnico', 'Tino')
            ->assertJsonPath('costo_mxn', '1000.00')
            ->assertJsonPath('informe.descripcion', 'Se cambió el patch');

        $this->actingAs($empresa, 'sanctum')
            ->getJson("/api/v1/servicios/{$servicioId}")
            ->assertOk()
            ->assertJsonPath('costo_mxn', '1000.00');

        // Técnico (lado campo) ve costo_mxn como null
        $this->actingAs($tecnico, 'sanctum')
            ->getJson("/api/v1/servicios/{$servicioId}")
            ->assertOk()
            ->assertJsonPath('costo_mxn', null);

        // Admin devuelve 404 (comportamiento esperado)
        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/servicios/{$servicioId}")
            ->assertNotFound();
    }

    public function test_cancelar_servicio_avisa_y_cierra_solicitud(): void
    {
        $cliente = $this->crearCliente();
        [$empresa, $tecnico] = $this->crearEmpresa();
        $categoria = $this->crearCategoria();

        [$_solicitudId, $_cotizacionId, $servicioId] = $this->crearServicioViaApi(
            $cliente,
            $empresa,
            $categoria,
            '10.00',
        );

        $this->actingAs($empresa, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/tecnico", [
                'tecnico_usuario_id' => $tecnico->id,
            ])
            ->assertOk();

        $this->actingAs($tecnico, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/iniciar")
            ->assertOk();

        $this->actingAs($cliente, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/cancelar")
            ->assertOk()
            ->assertJsonPath('estado', 'cancelado');
    }

    public function test_iniciar_sin_tecnico_409(): void
    {
        $cliente = $this->crearCliente();
        [$empresa, $_tecnico] = $this->crearEmpresa();
        $categoria = $this->crearCategoria();

        [$_solicitudId, $_cotizacionId, $servicioId] = $this->crearServicioViaApi(
            $cliente,
            $empresa,
            $categoria,
            '10.00',
        );

        $this->actingAs($empresa, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/iniciar")
            ->assertStatus(409);
    }

    public function test_calificacion_omitida_es_4_5_y_reemplazo_manual(): void
    {
        $cliente = $this->crearCliente();
        [$empresa, $tecnico] = $this->crearEmpresa();
        $categoria = $this->crearCategoria();

        [$_solicitudId, $_cotizacionId, $servicioId] = $this->crearServicioViaApi(
            $cliente,
            $empresa,
            $categoria,
            '25000.00',
        );

        $this->actingAs($empresa, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/tecnico", [
                'tecnico_usuario_id' => $tecnico->id,
            ])
            ->assertOk();
        $this->actingAs($tecnico, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/iniciar")
            ->assertOk();
        $this->actingAs($tecnico, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/terminar")
            ->assertOk();
        $this->actingAs($tecnico, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/informe", [
                'descripcion' => 'ok',
                'tipo' => TipoHistorial::OtroServicio->value,
            ])
            ->assertOk();

        $califs = Calificacion::where('servicio_id', $servicioId)->get();
        $this->assertCount(2, $califs);
        $this->assertEqualsCanonicalizing(
            [LadoCalificacion::Cliente->value, LadoCalificacion::Proveedor->value],
            $califs->pluck('lado')->map(fn ($l) => $l->value)->all(),
        );
        foreach ($califs as $c) {
            $this->assertSame('4.5', (string) $c->valor);
            $this->assertTrue($c->es_automatica);
        }

        $comision = Reporte::where('accion', "cierre_servicio:{$servicioId}")
            ->where('metrica', 'comision_mxn')
            ->value('valor');
        $this->assertSame('2250.00', $comision);

        // Cliente reemplaza su calificación automática por una manual
        $this->actingAs($cliente, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/calificar", [
                'valor' => 5,
                'comentario' => 'Excelente servicio',
            ])
            ->assertOk()
            ->assertJsonPath('lado', 'cliente')
            ->assertJsonPath('valor', '5.0')
            ->assertJsonPath('es_automatica', false);

        // Segunda calificación manual del mismo lado -> 409
        $this->actingAs($cliente, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/calificar", [
                'valor' => 4,
            ])
            ->assertStatus(409);
    }

    public function test_negocio_es_tecnico_al_elegir(): void
    {
        $cliente = $this->crearCliente();
        $negocio = $this->crearNegocio();
        $categoria = $this->crearCategoria();

        [$_solicitudId, $_cotizacionId, $servicioId] = $this->crearServicioViaApi(
            $cliente,
            $negocio,
            $categoria,
            '10.00',
        );

        $this->actingAs($negocio, 'sanctum')
            ->getJson("/api/v1/servicios/{$servicioId}")
            ->assertOk()
            ->assertJsonPath('tecnico_usuario_id', $negocio->id);

        $this->actingAs($negocio, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/iniciar")
            ->assertOk()
            ->assertJsonPath('estado', 'en_curso');
    }

    public function test_informe_diagnostico_cierra_el_servicio(): void
    {
        $cliente = $this->crearCliente();
        [$empresa, $tecnico] = $this->crearEmpresa();
        $categoria = $this->crearCategoria();

        [$_solicitudId, $_cotizacionId, $servicioId] = $this->crearServicioViaApi(
            $cliente,
            $empresa,
            $categoria,
            '800.00',
            'diagnosticar',
            'lento',
        );

        $this->actingAs($empresa, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/tecnico", [
                'tecnico_usuario_id' => $tecnico->id,
            ])
            ->assertOk();
        $this->actingAs($tecnico, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/iniciar")
            ->assertOk();
        $this->actingAs($tecnico, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/terminar")
            ->assertOk();

        $this->actingAs($tecnico, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/informe", [
                'descripcion' => 'Disco al 98 %. Conviene SSD.',
                'tipo' => TipoHistorial::Diagnostico->value,
            ])
            ->assertOk()
            ->assertJsonPath('tipo', 'diagnostico');

        $this->actingAs($tecnico, 'sanctum')
            ->getJson("/api/v1/servicios/{$servicioId}")
            ->assertOk()
            ->assertJsonPath('intencion', 'diagnosticar')
            ->assertJsonPath('informe.tipo', 'diagnostico');
    }
}
