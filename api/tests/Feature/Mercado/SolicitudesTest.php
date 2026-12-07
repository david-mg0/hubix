<?php

namespace Tests\Feature\Mercado;

use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Models\PerfilProveedor;
use App\Models\Usuario;
use App\Services\Compartido\PerfilesHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SolicitudesTest extends TestCase
{
    use RefreshDatabase;
    use MercadoFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->desactivarGeocoding();
    }

    public function test_publicar_solicitud_exige_cliente(): void
    {
        [$empresa] = $this->crearEmpresa();

        $this->actingAs($empresa, 'sanctum')
            ->postJson('/api/v1/solicitudes', [
                'titulo' => 'Equipo sin red',
                'descripcion' => 'El equipo no logra conectarse.',
                'categoria' => 'Redes',
                'intencion' => 'arreglar',
                'sintoma' => 'sin_internet',
                'ubicacion' => $this->ubicacionDemo(),
            ])
            ->assertStatus(403);
    }

    public function test_mercado_exige_proveedor(): void
    {
        $cliente = $this->crearCliente();

        $this->actingAs($cliente, 'sanctum')
            ->getJson('/api/v1/proveedor/solicitudes')
            ->assertStatus(403);
    }

    public function test_empresa_y_negocio_son_proveedor(): void
    {
        $perfilEmp = PerfilProveedor::create(['tipo' => 'empresa', 'nombre_comercial' => 'Emp', 'descripcion' => 'D']);
        $emp = Usuario::create([
            'nombre' => 'Emp',
            'correo' => 'emp.prov@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000010',
            'tipo_cuenta' => TipoCuenta::Empresa->value,
            'funcion' => FuncionProveedor::Administrativo->value,
            'perfil_proveedor_id' => $perfilEmp->id,
        ]);

        $perfilNeg = PerfilProveedor::create(['tipo' => 'persona', 'nombre_comercial' => 'Neg', 'descripcion' => 'D']);
        $neg = Usuario::create([
            'nombre' => 'Neg',
            'correo' => 'neg.prov@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000011',
            'tipo_cuenta' => TipoCuenta::Negocio->value,
            'funcion' => FuncionProveedor::AdministrativoCampo->value,
            'perfil_proveedor_id' => $perfilNeg->id,
        ]);

        $this->assertSame($perfilEmp->id, PerfilesHelper::exigirProveedor($emp));
        $this->assertSame($perfilNeg->id, PerfilesHelper::exigirProveedor($neg));
    }

    public function test_solicitud_rechaza_publicacion_sin_razon(): void
    {
        $cliente = $this->crearCliente();

        $this->actingAs($cliente, 'sanctum')
            ->postJson('/api/v1/solicitudes', [
                'titulo' => 'Equipo sin red',
                'descripcion' => 'El equipo no logra conectarse.',
                'intencion' => 'arreglar',
                'ubicacion' => $this->ubicacionDemo(),
            ])
            ->assertStatus(422);
    }

    public function test_publicar_sin_categoria_deriva_por_sintoma(): void
    {
        $cliente = $this->crearCliente();
        $this->crearCategoria('Redes');
        $this->crearCategoria('Hardware');

        $this->actingAs($cliente, 'sanctum')
            ->postJson('/api/v1/solicitudes', [
                'titulo' => 'No enciende',
                'descripcion' => 'Dell del almacén',
                'intencion' => 'arreglar',
                'sintoma' => 'no_enciende',
                'ubicacion' => $this->ubicacionDemo(),
            ])
            ->assertStatus(201)
            ->assertJsonPath('intencion', 'arreglar')
            ->assertJsonPath('sintoma', 'no_enciende')
            ->assertJsonPath('categoria', 'Hardware');
    }

    public function test_ubicacion_solicitud_expone_coords(): void
    {
        $cliente = $this->crearCliente();
        $this->crearCategoria('Redes');

        $res = $this->actingAs($cliente, 'sanctum')
            ->postJson('/api/v1/solicitudes', [
                'titulo' => 'Con coords',
                'descripcion' => 'Prueba ubicacion',
                'categoria' => 'Redes',
                'intencion' => 'arreglar',
                'sintoma' => 'sin_internet',
                'ubicacion' => $this->ubicacionDemo(),
            ])
            ->assertStatus(201);

        $this->assertArrayHasKey('latitud', $res->json('ubicacion'));
        $this->assertArrayHasKey('longitud', $res->json('ubicacion'));
    }
}
