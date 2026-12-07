<?php

namespace Tests\Feature\Cuentas;

use App\Enums\CodigoMarca;
use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Enums\TipoMarca;
use App\Enums\TipoPerfilCliente;
use App\Enums\TipoPerfilProveedor;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Sancion;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminMarcasDesbloqueoTest extends TestCase
{
    use RefreshDatabase;

    private function crearAdmin(): Usuario
    {
        return Usuario::create([
            'nombre' => 'Admin',
            'correo' => 'admin.d1@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000001',
            'tipo_cuenta' => TipoCuenta::Administrador->value,
        ]);
    }

    private function crearCliente(string $correo = 'ana@example.com'): Usuario
    {
        $perfil = PerfilCliente::create([
            'tipo' => TipoPerfilCliente::Persona->value,
        ]);

        return Usuario::create([
            'nombre' => 'Ana',
            'correo' => $correo,
            'contrasena_hash' => Hash::make('hash-original'),
            'telefono' => '6641234567',
            'tipo_cuenta' => TipoCuenta::Cliente->value,
            'perfil_cliente_id' => $perfil->id,
        ]);
    }

    private function crearProveedor(string $correo = 'luis@example.com'): Usuario
    {
        $perfil = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::Empresa->value,
            'nombre_comercial' => 'Soporte Norte',
            'descripcion' => 'Redes',
        ]);

        return Usuario::create([
            'nombre' => 'Luis',
            'correo' => $correo,
            'contrasena_hash' => Hash::make('hash-original'),
            'telefono' => '6641234567',
            'tipo_cuenta' => TipoCuenta::Empresa->value,
            'funcion' => FuncionProveedor::Administrativo->value,
            'perfil_proveedor_id' => $perfil->id,
        ]);
    }

    public function test_marca_con_codigo_valido(): void
    {
        $admin = $this->crearAdmin();
        $cliente = $this->crearCliente();

        $res = $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/usuarios/{$cliente->id}/marcas", [
            'tipo' => TipoMarca::Advertencia->value,
            'codigo' => CodigoMarca::UsoIndebidoReclamacion->value,
            'descripcion' => 'Abrió reclamaciones repetidas sin servicio.',
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('conteo_marcas', 0)
            ->assertJsonPath('advertencias_ciclo', 1)
            ->assertJsonPath('bloqueado', false)
            ->assertJsonPath('marcas.0.tipo', 'advertencia')
            ->assertJsonPath('marcas.0.codigo', 'uso_indebido_reclamacion')
            ->assertJsonPath('marcas.0.etiqueta', 'Uso indebido de reclamación');

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/admin/usuarios/{$cliente->id}")
            ->assertOk()
            ->assertJsonCount(1, 'marcas');
    }

    public function test_tres_advertencias_generan_sancion_automatica(): void
    {
        $admin = $this->crearAdmin();
        $cliente = $this->crearCliente();

        for ($i = 1; $i <= 3; $i++) {
            $res = $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/usuarios/{$cliente->id}/marcas", [
                'tipo' => TipoMarca::Advertencia->value,
                'codigo' => CodigoMarca::CancelacionReiteradaServicio->value,
                'descripcion' => "Advertencia {$i}",
            ]);
        }

        $res->assertStatus(201)
            ->assertJsonPath('conteo_marcas', 1)
            ->assertJsonPath('advertencias_ciclo', 0)
            ->assertJsonPath('bloqueado', false)
            ->assertJsonCount(4, 'marcas');

        $this->assertSame(4, Sancion::where('perfil_cliente_id', $cliente->perfil_cliente_id)->count());
    }

    public function test_tercera_sancion_bloquea_y_desbloqueo_ciclo_feliz(): void
    {
        $admin = $this->crearAdmin();
        $cliente = $this->crearCliente();

        foreach ([
            CodigoMarca::UsoIndebidoReclamacion->value,
            CodigoMarca::CancelacionReiteradaServicio->value,
            CodigoMarca::AlcanceDistintoSolicitud->value,
        ] as $codigo) {
            $res = $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/usuarios/{$cliente->id}/marcas", [
                'tipo' => TipoMarca::Sancion->value,
                'codigo' => $codigo,
                'descripcion' => "Detalle {$codigo}",
            ]);
        }

        $res->assertStatus(201)
            ->assertJsonPath('conteo_marcas', 3)
            ->assertJsonPath('bloqueado', true);

        $desbloqueo = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/usuarios/{$cliente->id}/desbloqueo");

        $desbloqueo->assertOk()
            ->assertJsonPath('bloqueado', false)
            ->assertJsonPath('conteo_marcas', 3)
            ->assertJsonCount(3, 'marcas');

        // Segundo desbloqueo devuelve 409
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/usuarios/{$cliente->id}/desbloqueo")
            ->assertStatus(409)
            ->assertExactJson(['detail' => 'El perfil no está bloqueado']);
    }

    public function test_codigo_de_proveedor_en_cliente_devuelve_422(): void
    {
        $admin = $this->crearAdmin();
        $cliente = $this->crearCliente();

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/usuarios/{$cliente->id}/marcas", [
            'tipo' => TipoMarca::Advertencia->value,
            'codigo' => CodigoMarca::ReiteracionVencimiento24h->value,
            'descripcion' => 'No aplica a cliente',
        ])->assertStatus(422);

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/usuarios/{$cliente->id}/marcas", [
            'tipo' => 'advertencia',
            'codigo' => 'codigo_inventado',
            'descripcion' => 'x',
        ])->assertStatus(422);
    }

    public function test_editar_cuenta_sin_y_con_contrasena_y_no_cambia_tipo_cuenta(): void
    {
        $admin = $this->crearAdmin();
        $cliente = $this->crearCliente();
        $hashAntes = $cliente->contrasena_hash;

        $this->actingAs($admin, 'sanctum')->patchJson("/api/v1/admin/usuarios/{$cliente->id}", [
            'nombre' => 'Ana Editada',
            'correo' => 'ana.nueva@example.com',
            'telefono' => '6649999999',
            'tipo_cuenta' => 'empresa',
            'perfil_proveedor_id' => (string) Str::uuid(),
        ])->assertOk()
            ->assertJsonPath('nombre', 'Ana Editada')
            ->assertJsonPath('correo', 'ana.nueva@example.com')
            ->assertJsonPath('tipo_cuenta', 'cliente')
            ->assertJsonPath('perfil_proveedor_id', null);

        $cliente->refresh();
        $this->assertSame($hashAntes, $cliente->contrasena_hash);

        $this->actingAs($admin, 'sanctum')->patchJson("/api/v1/admin/usuarios/{$cliente->id}", [
            'nombre' => 'Ana Editada',
            'correo' => 'ana.nueva@example.com',
            'telefono' => '6649999999',
            'contrasena' => 'nuevaClave9',
        ])->assertOk();

        $cliente->refresh();
        $this->assertTrue(Hash::check('nuevaClave9', $cliente->contrasena_hash));
    }

    public function test_desbloqueo_validaciones_y_permisos(): void
    {
        $admin = $this->crearAdmin();
        $cliente = $this->crearCliente();
        $proveedor = $this->crearProveedor();
        $inexistente = (string) Str::uuid();

        $this->postJson("/api/v1/admin/usuarios/{$proveedor->id}/desbloqueo")
            ->assertStatus(401);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/usuarios/{$inexistente}/desbloqueo")
            ->assertStatus(404)
            ->assertExactJson(['detail' => 'No existe esa cuenta']);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/usuarios/{$admin->id}/desbloqueo")
            ->assertStatus(422)
            ->assertExactJson(['detail' => 'El desbloqueo aplica a un perfil cliente o proveedor']);

        $this->actingAs($cliente, 'sanctum')
            ->postJson("/api/v1/admin/usuarios/{$proveedor->id}/desbloqueo")
            ->assertStatus(403)
            ->assertExactJson(['detail' => 'Solo el administrador de plataforma puede registrar clientes y proveedores']);
    }
}
