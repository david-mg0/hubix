<?php

namespace Tests\Feature\Servicios;

use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmpresaYConversionServiciosTest extends TestCase
{
    use RefreshDatabase;
    use ServiciosFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->desactivarGeocoding();
    }

    public function test_pedir_conversion_bloqueada_con_servicio_activo_y_permitida_al_cerrar(): void
    {
        $cliente = $this->crearCliente();
        [$empresa, $tecnico] = $this->crearEmpresa();
        $admin = $this->crearAdminPlataforma();
        $categoria = $this->crearCategoria();

        [$_solicitudId, $_cotizacionId, $servicioId] = $this->crearServicioViaApi(
            $cliente,
            $empresa,
            $categoria,
            '500.00',
        );

        // Con servicio pendiente/en curso, pedir conversión devuelve 409
        $this->actingAs($empresa, 'sanctum')
            ->postJson('/api/v1/empresa/conversion', ['hacia' => 'negocio'])
            ->assertStatus(409);

        // Asignamos técnico, iniciamos, terminamos y registramos informe para cerrar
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
                'descripcion' => 'Cerrado',
                'tipo' => 'mantenimiento',
            ])
            ->assertOk();

        // Ahora sin servicios activos sí permite pedir conversión
        $this->actingAs($empresa, 'sanctum')
            ->postJson('/api/v1/empresa/conversion', ['hacia' => 'negocio'])
            ->assertCreated()
            ->assertJsonPath('estado', 'solicitada');

        // Sin eliminar extras -> 409; eliminando el técnico extra -> 200
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/conversiones/{$empresa->perfil_proveedor_id}/autorizar", [
                'extras_a_eliminar' => [],
            ])
            ->assertStatus(409);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/conversiones/{$empresa->perfil_proveedor_id}/autorizar", [
                'extras_a_eliminar' => [$tecnico->id],
            ])
            ->assertOk()
            ->assertJsonPath('estado', 'autorizada');

        $empresa->refresh();
        $this->assertSame(TipoCuenta::Negocio, $empresa->tipo_cuenta);
        $this->assertSame(FuncionProveedor::AdministrativoCampo, $empresa->funcion);
    }

    public function test_informe_con_fotos_y_validaciones(): void
    {
        $cliente = $this->crearCliente();
        [$empresa, $tecnico] = $this->crearEmpresa();
        $categoria = $this->crearCategoria();

        [$_solicitudId, $_cotizacionId, $servicioId] = $this->crearServicioViaApi(
            $cliente,
            $empresa,
            $categoria,
            '1200.00',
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

        // Cambio de pieza sin detalle_pieza -> 422
        $this->actingAs($tecnico, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/informe", [
                'descripcion' => 'Se cambió pieza',
                'tipo' => 'cambio_de_pieza',
            ])
            ->assertUnprocessable();

        // Cambio de pieza con detalle y 2 fotos -> 200
        $this->actingAs($tecnico, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicioId}/informe", [
                'descripcion' => 'Se cambió fuente',
                'tipo' => 'cambio_de_pieza',
                'detalle_pieza' => 'Fuente 500W',
                'fotos' => [
                    ['url' => '/uploads/a.jpg', 'public_id' => 'a.jpg'],
                    ['url' => '/uploads/b.jpg'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('detalle_pieza', 'Fuente 500W')
            ->assertJsonCount(2, 'fotos');
    }
}
