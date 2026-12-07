<?php

namespace Tests\Feature\Mercado;

use App\Enums\EstadoEquipoComputo;
use App\Enums\EstadoSolicitud;
use App\Models\EquipoComputo;
use App\Models\Servicio;
use App\Models\Solicitud;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EquiposSolicitudTest extends TestCase
{
    use RefreshDatabase;
    use MercadoFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->desactivarGeocoding();
    }

    private function publicarCon($cliente, string $categoriaId, array $equipoIds)
    {
        return $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Equipo sin red',
            'descripcion' => 'No conecta',
            'categoria_id' => $categoriaId,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
            'equipo_ids' => $equipoIds,
        ]);
    }

    public function test_alta_equipo_nace_activo(): void
    {
        $cliente = $this->crearCliente();

        $this->actingAs($cliente, 'sanctum')
            ->postJson('/api/v1/equipos', ['nombre' => 'Laptop nueva'])
            ->assertStatus(201)
            ->assertJsonPath('estado', EstadoEquipoComputo::Activo->value);

        $this->actingAs($cliente, 'sanctum')
            ->getJson('/api/v1/equipos')
            ->assertStatus(200)
            ->assertJsonPath('0.estado', EstadoEquipoComputo::Activo->value);
    }

    public function test_selector_solo_activos_omite_inactivo_y_mantenimiento(): void
    {
        $cliente = $this->crearCliente();
        $categoria = $this->crearCategoria();

        $activoId = $this->actingAs($cliente, 'sanctum')
            ->postJson('/api/v1/equipos', ['nombre' => 'PC activa'])
            ->json('id');

        $inactivoId = $this->actingAs($cliente, 'sanctum')
            ->postJson('/api/v1/equipos', ['nombre' => 'PC baja'])
            ->json('id');
        $this->actingAs($cliente, 'sanctum')->deleteJson("/api/v1/equipos/{$inactivoId}")->assertStatus(204);

        $ocupadoId = $this->actingAs($cliente, 'sanctum')
            ->postJson('/api/v1/equipos', ['nombre' => 'PC en taller'])
            ->json('id');
        $this->publicarCon($cliente, $categoria->id, [$ocupadoId])->assertStatus(201);

        $todos = $this->actingAs($cliente, 'sanctum')->getJson('/api/v1/equipos')->assertStatus(200)->json();
        $mapa = collect($todos)->pluck('estado', 'nombre')->all();
        $this->assertSame([
            'PC activa' => 'activo',
            'PC baja' => 'inactivo',
            'PC en taller' => 'en_mantenimiento',
        ], $mapa);

        $soloActivos = $this->actingAs($cliente, 'sanctum')
            ->getJson('/api/v1/equipos?solo_activos=true')
            ->assertStatus(200)
            ->json();
        $this->assertSame([$activoId], array_column($soloActivos, 'id'));
    }

    public function test_publicar_vincula_varios_y_pasa_a_mantenimiento(): void
    {
        $cliente = $this->crearCliente();
        $categoria = $this->crearCategoria();

        $unoId = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/equipos', ['nombre' => 'NAS'])->json('id');
        $dosId = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/equipos', ['nombre' => 'Switch'])->json('id');

        $res = $this->publicarCon($cliente, $categoria->id, [$unoId, $dosId])->assertStatus(201);
        $equipos = $res->json('equipos');
        $this->assertCount(2, $equipos);
        $this->assertEqualsCanonicalizing(['NAS', 'Switch'], array_column($equipos, 'nombre'));
        $this->assertSame(['en_mantenimiento', 'en_mantenimiento'], array_column($equipos, 'estado'));
    }

    public function test_no_vincula_inactivo(): void
    {
        $cliente = $this->crearCliente();
        $categoria = $this->crearCategoria();
        $equipoId = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/equipos', ['nombre' => 'Vieja'])->json('id');
        $this->actingAs($cliente, 'sanctum')->deleteJson("/api/v1/equipos/{$equipoId}")->assertStatus(204);

        $res = $this->publicarCon($cliente, $categoria->id, [$equipoId])->assertStatus(409);
        $this->assertStringContainsString('activo', mb_strtolower($res->json('detail')));
    }

    public function test_equipo_en_una_sola_solicitud_abierta(): void
    {
        $cliente = $this->crearCliente();
        $categoria = $this->crearCategoria();
        $equipoId = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/equipos', ['nombre' => 'Router'])->json('id');

        $this->publicarCon($cliente, $categoria->id, [$equipoId])->assertStatus(201);
        $this->publicarCon($cliente, $categoria->id, [$equipoId])->assertStatus(409);
    }

    public function test_cancelar_solicitud_devuelve_equipos_a_activo(): void
    {
        $cliente = $this->crearCliente();
        $categoria = $this->crearCategoria();
        $equipoId = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/equipos', ['nombre' => 'Impresora'])->json('id');

        $solicitudId = $this->publicarCon($cliente, $categoria->id, [$equipoId])->assertStatus(201)->json('id');

        $this->actingAs($cliente, 'sanctum')
            ->postJson("/api/v1/solicitudes/{$solicitudId}/cancelar")
            ->assertStatus(200)
            ->assertJsonPath('equipos.0.estado', EstadoEquipoComputo::Activo->value);

        $this->assertSame(EstadoEquipoComputo::Activo, EquipoComputo::find($equipoId)->estado);
    }

    public function test_no_da_de_baja_equipo_en_mantenimiento(): void
    {
        $cliente = $this->crearCliente();
        $categoria = $this->crearCategoria();
        $equipoId = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/equipos', ['nombre' => 'Laptop'])->json('id');

        $this->publicarCon($cliente, $categoria->id, [$equipoId])->assertStatus(201);

        $this->actingAs($cliente, 'sanctum')
            ->deleteJson("/api/v1/equipos/{$equipoId}")
            ->assertStatus(409);
    }

    public function test_no_vincula_equipo_ajeno(): void
    {
        $dueno = $this->crearCliente();
        $otro = $this->crearCliente();
        $categoria = $this->crearCategoria();

        $equipoId = $this->actingAs($dueno, 'sanctum')->postJson('/api/v1/equipos', ['nombre' => 'NAS ajeno'])->json('id');
        $res = $this->publicarCon($otro, $categoria->id, [$equipoId]);
        $this->assertContains($res->status(), [404, 409]);
    }

    public function test_publicar_sin_equipos_sigue_permitido(): void
    {
        $cliente = $this->crearCliente();
        $categoria = $this->crearCategoria();

        $this->publicarCon($cliente, $categoria->id, [])
            ->assertStatus(201)
            ->assertJsonPath('equipos', []);
    }
}
