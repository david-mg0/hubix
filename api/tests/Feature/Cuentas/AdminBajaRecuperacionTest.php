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
use App\Models\HistorialServicio;
use App\Models\Participacion;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\TokenRecuperacion;
use App\Models\Usuario;
use App\Services\Cuentas\UsuariosService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminBajaRecuperacionTest extends TestCase
{
    use RefreshDatabase;

    private function crearAdmin(): Usuario
    {
        return Usuario::create([
            'nombre' => 'Admin',
            'correo' => 'admin.d2@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000001',
            'tipo_cuenta' => TipoCuenta::Administrador->value,
        ]);
    }

    private function crearCliente(): Usuario
    {
        $perfil = PerfilCliente::create(['tipo' => TipoPerfilCliente::Persona->value]);

        return Usuario::create([
            'nombre' => 'Ana',
            'correo' => 'ana.d2@example.com',
            'contrasena_hash' => Hash::make('secreta123'),
            'telefono' => '6641234567',
            'tipo_cuenta' => TipoCuenta::Cliente->value,
            'perfil_cliente_id' => $perfil->id,
        ]);
    }

    private function crearEmpresa(): array
    {
        $perfil = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::Empresa->value,
            'nombre_comercial' => 'Soporte Norte',
            'descripcion' => 'Redes',
        ]);

        $adminEmpresa = Usuario::create([
            'nombre' => 'Luis',
            'correo' => 'luis.d2@example.com',
            'contrasena_hash' => Hash::make('secreta123'),
            'telefono' => '6642222222',
            'tipo_cuenta' => TipoCuenta::Empresa->value,
            'funcion' => FuncionProveedor::Administrativo->value,
            'perfil_proveedor_id' => $perfil->id,
            'creado_en' => now()->subMinutes(10),
        ]);

        $tecnico = Usuario::create([
            'nombre' => 'Tino',
            'correo' => 'tino.d2@example.com',
            'contrasena_hash' => Hash::make('secreta123'),
            'telefono' => '6643333333',
            'tipo_cuenta' => TipoCuenta::Empresa->value,
            'funcion' => FuncionProveedor::Tecnico->value,
            'perfil_proveedor_id' => $perfil->id,
            'creado_en' => now(),
        ]);

        return [$adminEmpresa, $tecnico];
    }

    public function test_solicitud_de_baja_por_rol(): void
    {
        $cliente = $this->crearCliente();
        [$adminEmpresa, $tecnico] = $this->crearEmpresa();

        $this->actingAs($tecnico, 'sanctum')
            ->postJson('/api/v1/auth/baja')
            ->assertStatus(403);

        $this->actingAs($cliente, 'sanctum')
            ->postJson('/api/v1/auth/baja')
            ->assertStatus(204);

        $cliente->refresh();
        $this->assertNotNull($cliente->baja_solicitada_en);

        $this->actingAs($adminEmpresa, 'sanctum')
            ->postJson('/api/v1/auth/baja')
            ->assertStatus(204);
    }

    public function test_procesar_baja_empresa_corta_todas_las_cuentas_y_cancela_activos(): void
    {
        $admin = $this->crearAdmin();
        $cliente = $this->crearCliente();
        [$adminEmpresa, $tecnico] = $this->crearEmpresa();
        $categoria = CategoriaServicio::create(['nombre' => 'Soporte técnico']);

        $solActiva = Solicitud::create([
            'perfil_cliente_id' => $cliente->perfil_cliente_id,
            'categoria_id' => $categoria->id,
            'titulo' => 'Caso en curso',
            'descripcion' => 'Detalle',
            'estado' => EstadoSolicitud::Asignada->value,
        ]);
        $parActiva = Participacion::create([
            'solicitud_id' => $solActiva->id,
            'perfil_proveedor_id' => $adminEmpresa->perfil_proveedor_id,
            'estado' => EstadoParticipacion::Cotizada->value,
        ]);
        $cotActiva = Cotizacion::create([
            'solicitud_id' => $solActiva->id,
            'perfil_proveedor_id' => $adminEmpresa->perfil_proveedor_id,
            'participacion_id' => $parActiva->id,
            'descripcion' => 'Cot',
            'costo_mxn' => 500,
            'condiciones' => 'Contado',
            'estado' => EstadoCotizacion::Aceptada->value,
        ]);
        $servicio = Servicio::create([
            'solicitud_id' => $solActiva->id,
            'cotizacion_id' => $cotActiva->id,
            'perfil_proveedor_id' => $adminEmpresa->perfil_proveedor_id,
            'tecnico_usuario_id' => $tecnico->id,
            'estado' => EstadoServicio::PendienteHistorial->value,
        ]);

        $solAbierta = Solicitud::create([
            'perfil_cliente_id' => $cliente->perfil_cliente_id,
            'categoria_id' => $categoria->id,
            'titulo' => 'Caso abierto',
            'descripcion' => 'Detalle',
            'estado' => EstadoSolicitud::Abierta->value,
        ]);
        $parAbierta = Participacion::create([
            'solicitud_id' => $solAbierta->id,
            'perfil_proveedor_id' => $adminEmpresa->perfil_proveedor_id,
            'estado' => EstadoParticipacion::Cotizada->value,
        ]);
        $cotEnviada = Cotizacion::create([
            'solicitud_id' => $solAbierta->id,
            'perfil_proveedor_id' => $adminEmpresa->perfil_proveedor_id,
            'participacion_id' => $parAbierta->id,
            'descripcion' => 'Cot',
            'costo_mxn' => 300,
            'condiciones' => 'Contado',
            'estado' => EstadoCotizacion::Enviada->value,
        ]);

        $this->actingAs($adminEmpresa, 'sanctum')->postJson('/api/v1/auth/baja')->assertStatus(204);

        $res = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/usuarios/{$tecnico->id}/baja");

        $res->assertOk()
            ->assertJsonPath('id', $tecnico->id)
            ->assertJsonPath('baja_procesada', true);

        $adminEmpresa->refresh();
        $tecnico->refresh();
        $this->assertNotNull($adminEmpresa->baja_procesada_en);
        $this->assertNotNull($tecnico->baja_procesada_en);
        $this->assertFalse(Hash::check('secreta123', $adminEmpresa->contrasena_hash));
        $this->assertFalse(Hash::check('secreta123', $tecnico->contrasena_hash));

        $servicio->refresh();
        $solActiva->refresh();
        $cotEnviada->refresh();
        $this->assertSame(EstadoServicio::Cancelado, $servicio->estado);
        $this->assertSame(EstadoSolicitud::Cancelada, $solActiva->estado);
        $this->assertSame(EstadoCotizacion::Descartada, $cotEnviada->estado);

        $informe = HistorialServicio::where('servicio_id', $servicio->id)->first();
        $this->assertNotNull($informe);
        $this->assertSame(UsuariosService::INFORME_BAJA_PERFIL, $informe->descripcion);
    }

    public function test_recuperacion_contrasena_ciclo_completo(): void
    {
        $cliente = $this->crearCliente();

        // Correo inexistente siempre 204
        $this->postJson('/api/v1/auth/recuperar', ['correo' => 'noexiste@example.com'])
            ->assertStatus(204);

        $this->postJson('/api/v1/auth/recuperar', ['correo' => $cliente->correo])
            ->assertStatus(204);

        $registro = TokenRecuperacion::where('usuario_id', $cliente->id)->first();
        $this->assertNotNull($registro);
        $this->assertFalse($registro->usado);

        // Creamos un token conocido para probar confirmación
        $tokenPlano = 'token-prueba-seguro-123';
        TokenRecuperacion::create([
            'usuario_id' => $cliente->id,
            'token_hash' => hash('sha256', $tokenPlano),
            'expira_en' => now()->addMinutes(30),
            'usado' => false,
        ]);

        $this->postJson('/api/v1/auth/recuperar/confirmar', [
            'token' => $tokenPlano,
            'contrasena' => 'NuevaClave2026!',
        ])->assertStatus(204);

        $cliente->refresh();
        $this->assertTrue(Hash::check('NuevaClave2026!', $cliente->contrasena_hash));

        // Reusar token falla con 400
        $this->postJson('/api/v1/auth/recuperar/confirmar', [
            'token' => $tokenPlano,
            'contrasena' => 'OtraClave2026!',
        ])->assertStatus(400)
            ->assertExactJson(['detail' => 'Token inválido o ya usado']);
    }
}
