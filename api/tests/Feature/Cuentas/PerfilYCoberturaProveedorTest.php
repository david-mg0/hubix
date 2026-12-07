<?php

namespace Tests\Feature\Cuentas;

use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Enums\TipoPerfilProveedor;
use App\Models\PerfilProveedor;
use App\Models\PerfilProveedorCategoria;
use App\Models\PerfilProveedorIntencion;
use App\Models\PerfilProveedorRazon;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PerfilYCoberturaProveedorTest extends TestCase
{
    use RefreshDatabase;

    private function crearAdmin(): Usuario
    {
        return Usuario::create([
            'nombre' => 'Admin',
            'correo' => 'admin.cob@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000001',
            'tipo_cuenta' => TipoCuenta::Administrador->value,
        ]);
    }

    private function crearEmpresa(): array
    {
        $perfil = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::Empresa->value,
            'nombre_comercial' => 'Soporte Norte',
            'descripcion' => 'Redes',
        ]);

        $adminEmp = Usuario::create([
            'nombre' => 'Luis',
            'correo' => 'luis.cob@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6641111111',
            'tipo_cuenta' => TipoCuenta::Empresa->value,
            'funcion' => FuncionProveedor::Administrativo->value,
            'perfil_proveedor_id' => $perfil->id,
        ]);

        $tecnico = Usuario::create([
            'nombre' => 'Tino',
            'correo' => 'tino.cob@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6642222222',
            'tipo_cuenta' => TipoCuenta::Empresa->value,
            'funcion' => FuncionProveedor::Tecnico->value,
            'perfil_proveedor_id' => $perfil->id,
        ]);

        return [$perfil, $adminEmp, $tecnico];
    }

    public function test_tecnico_no_edita_perfil_propio_403(): void
    {
        [, , $tecnico] = $this->crearEmpresa();

        $this->actingAs($tecnico, 'sanctum')
            ->patchJson('/api/v1/proveedor/perfil', [
                'nombre_comercial' => 'X',
                'descripcion' => 'Y',
                'cobertura' => [
                    'intenciones' => ['arreglar'],
                    'razones' => [['intencion' => 'arreglar', 'codigo' => 'sin_internet']],
                ],
            ])->assertStatus(403);
    }

    public function test_administrativo_edita_y_consulta_perfil_propio_y_categorias(): void
    {
        [$perfil, $adminEmp] = $this->crearEmpresa();

        $this->actingAs($adminEmp, 'sanctum')
            ->patchJson('/api/v1/proveedor/perfil', [
                'nombre_comercial' => 'Soporte Norte',
                'descripcion' => 'Redes y hardware',
                'cobertura' => [
                    'intenciones' => ['arreglar', 'instalar'],
                    'razones' => [
                        ['intencion' => 'arreglar', 'codigo' => 'sin_internet'],
                        ['intencion' => 'instalar', 'codigo' => 'red'],
                    ],
                ],
            ])->assertOk()
            ->assertJsonPath('perfil_proveedor_id', $perfil->id)
            ->assertJsonPath('intenciones', ['arreglar', 'instalar'])
            ->assertJsonPath('categorias_derivadas', ['Redes']);

        $this->actingAs($adminEmp, 'sanctum')
            ->getJson('/api/v1/proveedor/perfil')
            ->assertOk()
            ->assertJsonPath('descripcion', 'Redes y hardware');

        $this->actingAs($adminEmp, 'sanctum')
            ->getJson('/api/v1/proveedor/categorias')
            ->assertOk()
            ->assertExactJson(['Redes']);
    }

    public function test_admin_consulta_y_edita_perfil_proveedor(): void
    {
        $admin = $this->crearAdmin();
        [$perfil] = $this->crearEmpresa();

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/admin/perfiles-proveedor/{$perfil->id}", [
                'nombre_comercial' => 'Soporte Norte',
                'descripcion' => 'Actualizado por admin API',
                'cobertura' => [
                    'intenciones' => ['instalar'],
                    'razones' => [['intencion' => 'instalar', 'codigo' => 'red']],
                ],
            ])->assertOk()
            ->assertJsonPath('intenciones', ['instalar'])
            ->assertJsonPath('razones.0.codigo', 'red');

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/admin/perfiles-proveedor/{$perfil->id}")
            ->assertOk()
            ->assertJsonPath('descripcion', 'Actualizado por admin API');
    }

    public function test_cobertura_invalida_devuelve_422_y_alta_persiste_tablas(): void
    {
        $admin = $this->crearAdmin();

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/proveedores', [
            'nombre' => 'Luis',
            'correo' => 'luis.bad@example.com',
            'contrasena' => 'secreta123',
            'telefono' => '6641234567',
            'tipo' => 'empresa',
            'nombre_comercial' => 'Norte',
            'descripcion' => 'Redes',
            'cobertura' => [
                'intenciones' => ['instalar'],
                'razones' => [['intencion' => 'arreglar', 'codigo' => 'no_enciende']],
            ],
        ])->assertStatus(422);

        $ok = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/proveedores', [
            'nombre' => 'Ana',
            'correo' => 'ana.cob@example.com',
            'contrasena' => 'secreta123',
            'telefono' => '6641234567',
            'tipo' => 'empresa',
            'nombre_comercial' => 'Cobertura',
            'descripcion' => 'Campo',
            'cobertura' => [
                'intenciones' => ['arreglar'],
                'razones' => [['intencion' => 'arreglar', 'codigo' => 'lento']],
            ],
        ])->assertStatus(201);

        $perfilId = $ok->json('perfil_proveedor_id');
        $this->assertSame(1, PerfilProveedorIntencion::where('perfil_proveedor_id', $perfilId)->count());
        $this->assertSame(1, PerfilProveedorRazon::where('perfil_proveedor_id', $perfilId)->count());
        $this->assertGreaterThanOrEqual(1, PerfilProveedorCategoria::where('perfil_proveedor_id', $perfilId)->count());
    }
}
