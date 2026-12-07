<?php

namespace Tests\Feature\CatalogoGeo;

use App\Enums\TipoCuenta;
use App\Enums\TipoPerfilCliente;
use App\Enums\TipoPerfilProveedor;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Usuario;
use App\Services\CatalogoGeo\ReportesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportesPerfilTest extends TestCase
{
    use RefreshDatabase;

    private function crearCliente(string $correo): Usuario
    {
        $perfil = PerfilCliente::create(['tipo' => TipoPerfilCliente::Persona]);

        return Usuario::create([
            'nombre' => 'Cliente',
            'correo' => $correo,
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000001',
            'tipo_cuenta' => TipoCuenta::Cliente,
            'perfil_cliente_id' => $perfil->id,
        ]);
    }

    public function test_cliente_solo_ve_sus_reportes(): void
    {
        $cliente = $this->crearCliente('c1@example.com');
        $otro = $this->crearCliente('c2@example.com');

        $svc = app(ReportesService::class);
        $svc->registrarReporte('a', 'publicar', '1', perfilClienteId: $cliente->perfil_cliente_id);
        $svc->registrarReporte('b', 'publicar', '1', perfilClienteId: $otro->perfil_cliente_id);

        Sanctum::actingAs($cliente);
        $resp = $this->getJson('/api/v1/reportes');
        $resp->assertOk()->assertJsonCount(1);
        $this->assertSame('a', $resp->json('0.accion'));
    }

    public function test_proveedor_no_consulta_reportes_de_perfil(): void
    {
        $perfilProv = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::Empresa,
            'nombre_comercial' => 'Norte',
            'descripcion' => 'Redes',
        ]);
        $empresa = Usuario::create([
            'nombre' => 'Empresa',
            'correo' => 'empresa@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000002',
            'tipo_cuenta' => TipoCuenta::Empresa,
            'perfil_proveedor_id' => $perfilProv->id,
        ]);
        $admin = Usuario::create([
            'nombre' => 'Admin',
            'correo' => 'admin@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000003',
            'tipo_cuenta' => TipoCuenta::Administrador,
        ]);

        app(ReportesService::class)->registrarReporte(
            'cotizar',
            'enviar',
            '1',
            perfilProveedorId: $perfilProv->id,
        );

        Sanctum::actingAs($empresa);
        $this->getJson('/api/v1/reportes')
            ->assertStatus(403)
            ->assertExactJson(['detail' => 'Solo un perfil cliente consulta sus reportes']);

        Sanctum::actingAs($admin);
        $resp = $this->getJson('/api/v1/admin/reportes?perfil_proveedor_id=' . $perfilProv->id);
        $resp->assertOk()->assertJsonCount(1);
        $this->assertSame('enviar', $resp->json('0.metrica'));
    }

    public function test_admin_no_usa_reportes_de_perfil(): void
    {
        $admin = Usuario::create([
            'nombre' => 'Admin',
            'correo' => 'a@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000004',
            'tipo_cuenta' => TipoCuenta::Administrador,
        ]);

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/reportes')
            ->assertStatus(403)
            ->assertExactJson(['detail' => 'Solo un perfil cliente consulta sus reportes']);
    }
}
