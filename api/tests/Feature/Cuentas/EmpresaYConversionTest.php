<?php

namespace Tests\Feature\Cuentas;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Enums\TipoPerfilCliente;
use App\Enums\TipoPerfilProveedor;
use App\Models\CategoriaServicio;
use App\Models\Cotizacion;
use App\Models\Participacion;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EmpresaYConversionTest extends TestCase
{
    use RefreshDatabase;

    private function crearAdmin(): Usuario
    {
        return Usuario::create([
            'nombre' => 'Admin',
            'correo' => 'admin.emp@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000001',
            'tipo_cuenta' => TipoCuenta::Administrador->value,
        ]);
    }

    private function crearEmpresa(): array
    {
        $perfil = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::Empresa->value,
            'nombre_comercial' => 'Empresa Demo',
            'descripcion' => 'Soporte',
        ]);

        $primera = Usuario::create([
            'nombre' => 'Luis',
            'correo' => 'luis.emp@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6641111111',
            'tipo_cuenta' => TipoCuenta::Empresa->value,
            'funcion' => FuncionProveedor::Administrativo->value,
            'perfil_proveedor_id' => $perfil->id,
            'creado_en' => now()->subMinutes(5),
        ]);

        return [$perfil, $primera];
    }

    public function test_crud_usuarios_empresa_y_reasignacion_de_tecnico(): void
    {
        [$perfil, $primera] = $this->crearEmpresa();

        $t1 = $this->actingAs($primera, 'sanctum')->postJson('/api/v1/empresa/usuarios', [
            'nombre' => 'Tino',
            'correo' => 'tino.emp@example.com',
            'contrasena' => 'secreta123',
            'telefono' => '6642222222',
            'funcion' => 'tecnico',
        ])->assertStatus(201)->json();

        $t2 = $this->actingAs($primera, 'sanctum')->postJson('/api/v1/empresa/usuarios', [
            'nombre' => 'Mario',
            'correo' => 'mario.emp@example.com',
            'contrasena' => 'secreta123',
            'telefono' => '6643333333',
            'funcion' => 'tecnico',
        ])->assertStatus(201)->json();

        $this->actingAs($primera, 'sanctum')
            ->getJson('/api/v1/empresa/usuarios')
            ->assertOk()
            ->assertJsonCount(3)
            ->assertJsonPath('0.primera', true);

        // No se puede dar de baja la primera cuenta
        $this->actingAs($primera, 'sanctum')
            ->postJson("/api/v1/empresa/usuarios/{$primera->id}/baja", [])
            ->assertStatus(409)
            ->assertExactJson(['detail' => 'La primera cuenta del alta no se da de baja como usuario']);

        // Crear un servicio activo asignado a $t1
        $clientePerfil = PerfilCliente::create(['tipo' => TipoPerfilCliente::Persona->value]);
        $cat = CategoriaServicio::create(['nombre' => 'Hardware']);
        $sol = Solicitud::create([
            'perfil_cliente_id' => $clientePerfil->id,
            'categoria_id' => $cat->id,
            'titulo' => 'PC',
            'descripcion' => 'No enciende',
            'estado' => EstadoSolicitud::Asignada->value,
        ]);
        $par = Participacion::create([
            'solicitud_id' => $sol->id,
            'perfil_proveedor_id' => $perfil->id,
            'estado' => EstadoParticipacion::Cotizada->value,
        ]);
        $cot = Cotizacion::create([
            'solicitud_id' => $sol->id,
            'perfil_proveedor_id' => $perfil->id,
            'participacion_id' => $par->id,
            'descripcion' => 'Cot',
            'costo_mxn' => 200,
            'condiciones' => 'Contado',
            'estado' => EstadoCotizacion::Aceptada->value,
        ]);
        $srv = Servicio::create([
            'solicitud_id' => $sol->id,
            'cotizacion_id' => $cot->id,
            'perfil_proveedor_id' => $perfil->id,
            'tecnico_usuario_id' => $t1['id'],
            'estado' => EstadoServicio::EnCurso->value,
        ]);

        // Baja sin reemplazo falla con 409
        $this->actingAs($primera, 'sanctum')
            ->postJson("/api/v1/empresa/usuarios/{$t1['id']}/baja", [])
            ->assertStatus(409);

        // Baja con reemplazo reasigna el servicio y da de baja
        $this->actingAs($primera, 'sanctum')
            ->postJson("/api/v1/empresa/usuarios/{$t1['id']}/baja", [
                'tecnico_reemplazo_id' => $t2['id'],
            ])->assertOk()
            ->assertJsonPath('baja_procesada', true);

        $srv->refresh();
        $this->assertSame($t2['id'], $srv->tecnico_usuario_id);
    }

    public function test_conversion_empresa_a_negocio_y_rechazo_autorizacion(): void
    {
        $admin = $this->crearAdmin();
        [$perfil, $primera] = $this->crearEmpresa();

        $extra = $this->actingAs($primera, 'sanctum')->postJson('/api/v1/empresa/usuarios', [
            'nombre' => 'Tino',
            'correo' => 'tino.conv@example.com',
            'contrasena' => 'secreta123',
            'telefono' => '6642222222',
            'funcion' => 'tecnico',
        ])->assertStatus(201)->json();

        $this->actingAs($primera, 'sanctum')
            ->getJson('/api/v1/empresa/conversion/estado')
            ->assertOk()
            ->assertJsonPath('puede_pedir', true)
            ->assertJsonPath('conversion_pendiente', false);

        $this->actingAs($primera, 'sanctum')
            ->postJson('/api/v1/empresa/conversion', ['hacia' => 'negocio'])
            ->assertStatus(201)
            ->assertJsonPath('estado', 'solicitada')
            ->assertJsonPath('desde', 'empresa')
            ->assertJsonPath('hacia', 'negocio')
            ->assertJsonPath('extras.0', $extra['id']);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/conversiones')
            ->assertOk()
            ->assertJsonCount(1);

        // Rechazar
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/conversiones/{$perfil->id}/rechazar")
            ->assertOk()
            ->assertJsonPath('estado', 'rechazada');

        // Volver a pedir y autorizar
        $this->actingAs($primera, 'sanctum')
            ->postJson('/api/v1/empresa/conversion', ['hacia' => 'negocio'])
            ->assertStatus(201);

        // Sin confirmar extras -> 409
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/conversiones/{$perfil->id}/autorizar", ['extras_a_eliminar' => []])
            ->assertStatus(409);

        // Confirmando extras -> 200 y convierte a negocio
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/conversiones/{$perfil->id}/autorizar", [
                'extras_a_eliminar' => [$extra['id']],
            ])->assertOk()
            ->assertJsonPath('estado', 'autorizada');

        $primera->refresh();
        $this->assertSame(TipoCuenta::Negocio, $primera->tipo_cuenta);
        $this->assertSame(FuncionProveedor::AdministrativoCampo, $primera->funcion);
    }
}
