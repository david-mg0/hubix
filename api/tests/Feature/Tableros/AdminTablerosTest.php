<?php

namespace Tests\Feature\Tableros;

use App\Enums\CodigoMarca;
use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\TipoCuenta;
use App\Enums\TipoMarca;
use App\Enums\TipoPerfilCliente;
use App\Enums\TipoPerfilProveedor;
use App\Models\Auditoria;
use App\Models\CategoriaServicio;
use App\Models\Cotizacion;
use App\Models\Participacion;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Reporte;
use App\Models\Sancion;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminTablerosTest extends TestCase
{
    use RefreshDatabase;

    private function crearAdmin(): Usuario
    {
        return Usuario::create([
            'nombre' => 'Admin',
            'correo' => 'admin@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000010',
            'tipo_cuenta' => TipoCuenta::Administrador,
        ]);
    }

    private function crearCliente(): Usuario
    {
        $perfil = PerfilCliente::create(['tipo' => TipoPerfilCliente::Persona]);

        return Usuario::create([
            'nombre' => 'Cliente',
            'correo' => 'cliente@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000011',
            'tipo_cuenta' => TipoCuenta::Cliente,
            'perfil_cliente_id' => $perfil->id,
        ]);
    }

    public function test_endpoints_admin_requieren_administrador(): void
    {
        $this->getJson('/api/v1/admin/tablero')->assertStatus(401);
        $this->getJson('/api/v1/admin/ingresos')->assertStatus(401);
        $this->getJson('/api/v1/admin/auditoria')->assertStatus(401);

        Sanctum::actingAs($this->crearCliente());
        $this->getJson('/api/v1/admin/tablero')->assertStatus(403);
        $this->getJson('/api/v1/admin/ingresos')->assertStatus(403);
        $this->getJson('/api/v1/admin/auditoria')->assertStatus(403);
    }

    public function test_admin_tablero_estructura_sin_esp32(): void
    {
        $admin = $this->crearAdmin();
        Sanctum::actingAs($admin);

        $resp = $this->getJson('/api/v1/admin/tablero');
        $resp->assertOk()
            ->assertJsonStructure([
                'kpis' => [
                    'solicitudes_abiertas',
                    'servicios_activos',
                    'perfiles_bloqueados',
                    'clientes_activos',
                    'proveedores_activos',
                    'cuentas_en_baja',
                ],
                'vigilancia',
                'solicitudes_atencion',
                'servicios_activos',
                'cobertura_categorias',
                'cobertura_pares',
                'padron_reciente',
                'inicio' => [
                    'nuevas_24h',
                    'en_proceso',
                    'comision' => ['total', 'base', 'cierres', 'serie', 'etiquetas'],
                    'crecimiento' => ['total', 'meta', 'serie', 'etiquetas'],
                    'mix',
                ],
            ]);

        $this->assertArrayNotHasKey('dispositivos_esp32', $resp->json('kpis'));
    }

    public function test_admin_ingresos_calcula_comisiones_sin_alquiler(): void
    {
        $admin = $this->crearAdmin();
        $cliPerfil = PerfilCliente::create(['tipo' => TipoPerfilCliente::Persona]);
        $provPerfil = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::Empresa,
            'nombre_comercial' => 'Redes BC',
            'descripcion' => 'Redes y soporte',
        ]);
        $cat = CategoriaServicio::create(['nombre' => 'Redes']);
        $sol = Solicitud::create([
            'perfil_cliente_id' => $cliPerfil->id,
            'categoria_id' => $cat->id,
            'titulo' => 'Router caído',
            'descripcion' => 'No da red',
            'estado' => EstadoSolicitud::Cerrada->value,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'creado_en' => now(),
        ]);
        $part = Participacion::create([
            'solicitud_id' => $sol->id,
            'perfil_proveedor_id' => $provPerfil->id,
            'estado' => EstadoParticipacion::Cotizada->value,
        ]);
        $cot = Cotizacion::create([
            'solicitud_id' => $sol->id,
            'perfil_proveedor_id' => $provPerfil->id,
            'participacion_id' => $part->id,
            'descripcion' => 'Revisión y cambio',
            'condiciones' => 'Garantía 30 días',
            'costo_mxn' => 1650,
            'plazo_inicio_horas' => 24,
            'estado' => EstadoCotizacion::Aceptada->value,
        ]);
        $srv = Servicio::create([
            'solicitud_id' => $sol->id,
            'cotizacion_id' => $cot->id,
            'perfil_proveedor_id' => $provPerfil->id,
            'estado' => EstadoServicio::Cerrado->value,
            'creado_en' => now(),
        ]);

        foreach ([
            'comision_mxn' => '82.50',
            'comision_pct' => '5.00',
            'costo_mxn' => '1650.00',
            'cotizacion_id' => $cot->id,
        ] as $metrica => $valor) {
            Reporte::create([
                'accion' => "cierre_servicio:{$srv->id}",
                'metrica' => $metrica,
                'valor' => $valor,
                'perfil_proveedor_id' => $provPerfil->id,
                'fecha' => now(),
            ]);
        }

        Sanctum::actingAs($admin);
        $resp = $this->getJson('/api/v1/admin/ingresos');
        $resp->assertOk();

        $body = $resp->json();
        $this->assertArrayNotHasKey('alquiler', $body);
        $this->assertSame(1, $body['cierres']);
        $this->assertEquals(82.5, $body['comision_total_mxn']);
        $this->assertEquals(1650.0, $body['comision_base_mxn']);
        $this->assertSame($srv->id, $body['comisiones'][0]['servicio_id']);
        $this->assertSame('Router caído', $body['comisiones'][0]['titulo']);
    }

    public function test_admin_auditoria_reconstruye_y_filtra(): void
    {
        $admin = $this->crearAdmin();
        $provPerfil = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::Empresa,
            'nombre_comercial' => 'PC Tijuana',
            'descripcion' => 'Soporte TI',
        ]);
        Sancion::create([
            'perfil_proveedor_id' => $provPerfil->id,
            'tipo' => TipoMarca::Advertencia->value,
            'codigo' => CodigoMarca::ServicioSinIniciar->value,
            'descripcion' => 'Demora',
            'creada_en' => now(),
        ]);

        Sanctum::actingAs($admin);
        $resp = $this->getJson('/api/v1/admin/auditoria');
        $resp->assertOk();
        $this->assertGreaterThanOrEqual(2, $resp->json('total'));

        $filtrado = $this->getJson('/api/v1/admin/auditoria?accion=marca&entidad=sancion');
        $filtrado->assertOk();
        $this->assertSame(1, $filtrado->json('total'));
        $this->assertSame('Advertencia · Servicio asignado sin iniciar', $filtrado->json('eventos.0.entidad_nombre'));

        // Con registros persistidos en auditoria
        Auditoria::create([
            'actor_usuario_id' => $admin->id,
            'accion' => 'alta_cuenta',
            'entidad' => 'perfil_proveedor',
            'entidad_id' => $provPerfil->id,
            'detalle' => 'alta manual',
            'creado_en' => now(),
        ]);

        $persistido = $this->getJson('/api/v1/admin/auditoria');
        $persistido->assertOk();
        $this->assertSame(1, $persistido->json('total'));
        $this->assertSame('Admin', $persistido->json('eventos.0.actor_nombre'));
        $this->assertSame('PC Tijuana', $persistido->json('eventos.0.entidad_nombre'));
    }
}
