<?php

namespace Tests\Feature\CatalogoGeo;

use App\Enums\TipoCuenta;
use App\Enums\TipoPerfilCliente;
use App\Models\Auditoria;
use App\Models\PerfilCliente;
use App\Models\TarifaTramo;
use App\Models\Usuario;
use App\Services\CatalogoGeo\ReportesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCatalogoGeoTest extends TestCase
{
    use RefreshDatabase;

    private function crearAdmin(): Usuario
    {
        return Usuario::create([
            'nombre' => 'Admin',
            'correo' => 'admin@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000001',
            'tipo_cuenta' => TipoCuenta::Administrador,
        ]);
    }

    public function test_reportes_admin_listado(): void
    {
        $admin = $this->crearAdmin();
        $perfil = PerfilCliente::create(['tipo' => TipoPerfilCliente::Persona]);
        app(ReportesService::class)->registrarReporte('demo', 'conteo', '1', perfilClienteId: $perfil->id);

        Sanctum::actingAs($admin);
        $resp = $this->getJson('/api/v1/admin/reportes');
        $resp->assertOk()->assertJsonCount(1);
        $this->assertSame('conteo', $resp->json('0.metrica'));
    }

    public function test_tarifas_defecto_sin_alquiler(): void
    {
        $admin = $this->crearAdmin();
        Sanctum::actingAs($admin);

        $resp = $this->getJson('/api/v1/admin/tarifas');
        $resp->assertOk();
        $this->assertCount(4, $resp->json('tramos'));
        $this->assertArrayNotHasKey('alquiler', $resp->json());
        $this->assertSame('0.00', $resp->json('tramos.0.costo_desde_mxn'));
        $this->assertSame('5.00', $resp->json('tramos.0.porcentaje'));
    }

    public function test_editar_tramo_tarifa_y_auditoria(): void
    {
        $admin = $this->crearAdmin();
        $tramo = TarifaTramo::create([
            'costo_desde_mxn' => '0.00',
            'costo_hasta_mxn' => '1999.00',
            'porcentaje' => '5.00',
            'actualizado_en' => now(),
        ]);

        Sanctum::actingAs($admin);
        $resp = $this->patchJson('/api/v1/admin/tarifas/tramos', [
            'id' => $tramo->id,
            'porcentaje' => 6.5,
        ]);

        $resp->assertOk();
        $this->assertSame('6.50', $resp->json('tramos.0.porcentaje'));
        $this->assertArrayNotHasKey('alquiler', $resp->json());

        $this->assertDatabaseHas('auditoria', [
            'actor_usuario_id' => $admin->id,
            'accion' => 'edicion_tarifas',
            'entidad' => 'tarifa_tramo',
            'entidad_id' => $tramo->id,
        ]);
    }

    public function test_editar_tramo_inexistente_devuelve_404(): void
    {
        Sanctum::actingAs($this->crearAdmin());
        $this->patchJson('/api/v1/admin/tarifas/tramos', [
            'id' => Str::uuid()->toString(),
            'porcentaje' => 6,
        ])->assertStatus(404)
            ->assertExactJson(['detail' => 'No existe ese tramo']);
    }

    public function test_sintomas_devuelve_guia_publicacion(): void
    {
        Sanctum::actingAs($this->crearAdmin());
        $resp = $this->getJson('/api/v1/sintomas');
        $resp->assertOk()
            ->assertJsonStructure([
                'intenciones' => [['valor', 'etiqueta', 'texto']],
                'sintomas' => [['valor', 'etiqueta', 'categoria', 'ejemplo']],
                'razones' => ['arreglar', 'diagnosticar', 'instalar', 'asesoria'],
            ]);
    }

    public function test_subir_foto_caso_local_y_cloudinary(): void
    {
        Storage::fake('uploads');
        config([
            'nexora.cloudinary.url' => '',
            'nexora.cloudinary.cloud_name' => '',
            'nexora.cloudinary.api_key' => '',
            'nexora.cloudinary.api_secret' => '',
        ]);

        Sanctum::actingAs($this->crearAdmin());

        $archivo = UploadedFile::fake()->image('evidencia.png', 10, 10);
        $local = $this->post('/api/v1/archivos', ['archivo' => $archivo]);
        $local->assertStatus(201);
        $this->assertStringStartsWith('/uploads/', $local->json('url'));
        $this->assertNotNull($local->json('public_id'));
        $this->assertSame(0, $local->json('orden'));

        config(['nexora.cloudinary.url' => 'cloudinary://key123:secret456@demo_cloud']);
        Http::fake([
            'https://api.cloudinary.com/v1_1/demo_cloud/auto/upload' => Http::response([
                'public_id' => 'nexora/casos/foto1',
                'secure_url' => 'https://res.cloudinary.com/demo_cloud/image/upload/nexora/casos/foto1.png',
            ], 200),
        ]);

        $remota = $this->post('/api/v1/archivos', [
            'archivo' => UploadedFile::fake()->image('evidencia2.png', 10, 10),
        ]);
        $remota->assertStatus(201)
            ->assertExactJson([
                'id' => null,
                'url' => 'https://res.cloudinary.com/demo_cloud/image/upload/nexora/casos/foto1.png',
                'public_id' => null,
                'orden' => 0,
            ]);
    }

    public function test_subir_foto_extension_invalida_devuelve_422(): void
    {
        Sanctum::actingAs($this->crearAdmin());

        $archivo = UploadedFile::fake()->create('malware.exe', 10);
        $this->postJson('/api/v1/archivos', ['archivo' => $archivo])
            ->assertStatus(422)
            ->assertJsonStructure(['detail' => [['loc', 'msg', 'type']]]);
    }

    public function test_admin_subir_archivo_omitido_y_enviado(): void
    {
        Storage::fake('uploads');
        config([
            'nexora.cloudinary.url' => '',
            'nexora.cloudinary.cloud_name' => '',
            'nexora.cloudinary.api_key' => '',
            'nexora.cloudinary.api_secret' => '',
        ]);

        Sanctum::actingAs($this->crearAdmin());

        $omitido = $this->post('/api/v1/admin/archivos', [
            'archivo' => UploadedFile::fake()->image('doc.png'),
            'carpeta' => 'nexora/docs',
        ]);
        $omitido->assertOk()
            ->assertJson(['estado' => 'omitido']);
        $this->assertStringStartsWith('/uploads/', $omitido->json('referencia'));

        config(['nexora.cloudinary.url' => 'cloudinary://key123:secret456@demo_cloud']);
        Http::fake([
            'https://api.cloudinary.com/v1_1/demo_cloud/auto/upload' => Http::response([
                'public_id' => 'nexora/docs/doc1',
                'secure_url' => 'https://res.cloudinary.com/demo_cloud/image/upload/nexora/docs/doc1.png',
            ], 200),
        ]);

        $enviado = $this->post('/api/v1/admin/archivos', [
            'archivo' => UploadedFile::fake()->image('doc.png'),
            'carpeta' => 'nexora/docs',
        ]);
        $enviado->assertOk()
            ->assertExactJson([
                'estado' => 'enviado',
                'detalle' => 'subido',
                'referencia' => 'https://res.cloudinary.com/demo_cloud/image/upload/nexora/docs/doc1.png',
            ]);
    }
}
