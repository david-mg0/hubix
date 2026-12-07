<?php

namespace Tests\Feature\Cuentas;

use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Models\Auditoria;
use App\Models\Ubicacion;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistroYAltasTest extends TestCase
{
    use RefreshDatabase;

    private const UBICACION = [
        'calle_numero' => 'Calle 1',
        'colonia' => 'Centro',
        'ciudad' => 'Tijuana',
        'estado' => 'Baja California',
        'codigo_postal' => '22000',
    ];

    private const COBERTURA = [
        'intenciones' => ['arreglar'],
        'razones' => [
            ['intencion' => 'arreglar', 'codigo' => 'sin_internet'],
        ],
    ];

    private function crearAdmin(): Usuario
    {
        return Usuario::create([
            'nombre' => 'Admin',
            'correo' => 'admin.reg@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000001',
            'tipo_cuenta' => TipoCuenta::Administrador->value,
        ]);
    }

    public function test_alta_publica_no_existe_y_sin_token_401(): void
    {
        $this->postJson('/api/v1/auth/registro/cliente', [])->assertStatus(404);
        $this->postJson('/api/v1/admin/clientes', [])->assertStatus(401);
    }

    public function test_alta_administrador_y_correo_duplicado(): void
    {
        $admin = $this->crearAdmin();

        $res = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/administradores', [
            'nombre' => 'Segundo Admin',
            'correo' => 'ADMIN2@EXAMPLE.COM',
            'contrasena' => 'secreta123',
            'telefono' => '664-111-2233',
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('correo', 'admin2@example.com')
            ->assertJsonPath('telefono', '6641112233')
            ->assertJsonPath('tipo_cuenta', 'administrador');

        $this->assertTrue(Auditoria::where('accion', 'alta_cuenta')->where('entidad_id', $res->json('id'))->exists());

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/administradores', [
            'nombre' => 'Duplicado',
            'correo' => 'admin2@example.com',
            'contrasena' => 'secreta123',
            'telefono' => '6641112233',
        ])->assertStatus(409)
            ->assertExactJson(['detail' => 'El correo ya está registrado']);
    }

    public function test_alta_cliente_persona_sin_ubicacion_y_validaciones(): void
    {
        $admin = $this->crearAdmin();

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/clientes', [
            'nombre' => 'Ana',
            'correo' => 'Ana@Example.com',
            'contrasena' => 'secreta123',
            'telefono' => '6641234567',
            'tipo' => 'persona',
        ])->assertStatus(201)
            ->assertJsonPath('correo', 'ana@example.com')
            ->assertJsonPath('tipo_cuenta', 'cliente');

        $this->assertSame(0, Ubicacion::count());

        // Empresa sin nombre_comercial -> 422
        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/clientes', [
            'nombre' => 'Ana',
            'correo' => 'emp@example.com',
            'contrasena' => 'secreta123',
            'telefono' => '6641234567',
            'tipo' => 'empresa',
            'ubicacion' => self::UBICACION,
        ])->assertStatus(422);

        // Tipo establecimiento rechazado -> 422
        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/clientes', [
            'nombre' => 'Ana',
            'correo' => 'est@example.com',
            'contrasena' => 'secreta123',
            'telefono' => '6641234567',
            'tipo' => 'establecimiento',
        ])->assertStatus(422);

        // Código postal de 3 dígitos -> 422
        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/clientes', [
            'nombre' => 'Ana',
            'correo' => 'cp@example.com',
            'contrasena' => 'secreta123',
            'telefono' => '6641234567',
            'tipo' => 'persona',
            'ubicacion' => array_merge(self::UBICACION, ['codigo_postal' => '220']),
        ])->assertStatus(422);
    }

    public function test_alta_empresa_y_negocio_n7(): void
    {
        $admin = $this->crearAdmin();

        $emp = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/proveedores', [
            'nombre' => 'Luis',
            'correo' => 'luis.n7@example.com',
            'contrasena' => 'secreta123',
            'telefono' => '6642222222',
            'tipo' => 'empresa',
            'nombre_comercial' => 'Norte',
            'descripcion' => 'Redes',
            'cobertura' => self::COBERTURA,
            'ubicacion' => self::UBICACION,
        ]);

        $emp->assertStatus(201)
            ->assertJsonPath('tipo_cuenta', TipoCuenta::Empresa->value)
            ->assertJsonPath('funcion', FuncionProveedor::Administrativo->value);

        $neg = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/negocios', [
            'nombre' => 'Nora',
            'correo' => 'nora.n7@example.com',
            'contrasena' => 'secreta123',
            'telefono' => '6644444444',
            'tipo' => 'persona',
            'nombre_comercial' => 'Taller Uno',
            'descripcion' => 'Campo',
            'cobertura' => self::COBERTURA,
        ]);

        $neg->assertStatus(201)
            ->assertJsonPath('tipo_cuenta', TipoCuenta::Negocio->value)
            ->assertJsonPath('funcion', FuncionProveedor::AdministrativoCampo->value);
    }
}
