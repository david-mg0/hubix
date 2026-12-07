<?php

namespace Tests\Feature\Mercado;

use App\Enums\EstadoEquipoComputo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EquiposClienteTest extends TestCase
{
    use RefreshDatabase;
    use MercadoFixtures;

    public function test_cliente_alta_lista_y_baja_equipo(): void
    {
        $cliente = $this->crearCliente();

        $res = $this->actingAs($cliente, 'sanctum')
            ->postJson('/api/v1/equipos', ['nombre' => 'Laptop oficina'])
            ->assertStatus(201)
            ->assertJsonPath('nombre', 'Laptop oficina')
            ->assertJsonPath('estado', EstadoEquipoComputo::Activo->value);

        $equipoId = $res->json('id');

        $this->actingAs($cliente, 'sanctum')
            ->getJson('/api/v1/equipos')
            ->assertStatus(200)
            ->assertJsonCount(1);

        $this->actingAs($cliente, 'sanctum')
            ->deleteJson("/api/v1/equipos/{$equipoId}")
            ->assertStatus(204);

        $this->actingAs($cliente, 'sanctum')
            ->getJson('/api/v1/equipos')
            ->assertStatus(200)
            ->assertJsonCount(1)
            ->assertJsonPath('0.estado', EstadoEquipoComputo::Inactivo->value);

        $this->actingAs($cliente, 'sanctum')
            ->getJson('/api/v1/equipos?solo_activos=true')
            ->assertStatus(200)
            ->assertExactJson([]);
    }

    public function test_nombre_duplicado_409(): void
    {
        $cliente = $this->crearCliente();

        $this->actingAs($cliente, 'sanctum')
            ->postJson('/api/v1/equipos', ['nombre' => 'PC'])
            ->assertStatus(201);

        $this->actingAs($cliente, 'sanctum')
            ->postJson('/api/v1/equipos', ['nombre' => 'pc'])
            ->assertStatus(409)
            ->assertExactJson(['detail' => 'Ese equipo ya está registrado']);
    }

    public function test_proveedor_no_gestiona_equipos(): void
    {
        [$empresa] = $this->crearEmpresa();

        $this->actingAs($empresa, 'sanctum')
            ->getJson('/api/v1/equipos')
            ->assertStatus(403);
    }

    public function test_no_borra_equipo_ajeno(): void
    {
        $dueno = $this->crearCliente();
        $otro = $this->crearCliente();

        $equipoId = $this->actingAs($dueno, 'sanctum')
            ->postJson('/api/v1/equipos', ['nombre' => 'NAS'])
            ->assertStatus(201)
            ->json('id');

        $this->actingAs($otro, 'sanctum')
            ->deleteJson("/api/v1/equipos/{$equipoId}")
            ->assertStatus(404);
    }
}
