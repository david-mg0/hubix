<?php

namespace Tests\Feature\Tableros;

use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Enums\TipoPerfilCliente;
use App\Enums\TipoPerfilProveedor;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TableroProveedorTest extends TestCase
{
    use RefreshDatabase;

    private function crearProveedorAdmin(): Usuario
    {
        $perfil = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::Empresa,
            'nombre_comercial' => 'Taller Norte',
            'descripcion' => 'Soporte técnico',
        ]);

        return Usuario::create([
            'nombre' => 'Admin proveedor',
            'correo' => 'proveedor@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000000',
            'tipo_cuenta' => TipoCuenta::Empresa,
            'funcion' => FuncionProveedor::Administrativo,
            'perfil_proveedor_id' => $perfil->id,
        ]);
    }

    private function crearTecnico(): Usuario
    {
        $perfil = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::Empresa,
            'nombre_comercial' => 'Taller Sur',
            'descripcion' => 'Soporte técnico',
        ]);

        return Usuario::create([
            'nombre' => 'Técnico',
            'correo' => 'tecnico@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000001',
            'tipo_cuenta' => TipoCuenta::Empresa,
            'funcion' => FuncionProveedor::Tecnico,
            'perfil_proveedor_id' => $perfil->id,
        ]);
    }

    private function crearCliente(): Usuario
    {
        $perfil = PerfilCliente::create([
            'tipo' => TipoPerfilCliente::Persona,
        ]);

        return Usuario::create([
            'nombre' => 'Cliente',
            'correo' => 'cliente@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000002',
            'tipo_cuenta' => TipoCuenta::Cliente,
            'perfil_cliente_id' => $perfil->id,
        ]);
    }

    public function test_tablero_proveedor_rechaza_cliente_y_tecnico(): void
    {
        Sanctum::actingAs($this->crearCliente());
        $this->getJson('/api/v1/proveedor/tablero')->assertStatus(403);

        Sanctum::actingAs($this->crearTecnico());
        $this->getJson('/api/v1/proveedor/tablero')->assertStatus(403);
    }

    public function test_tablero_proveedor_rechaza_admin_plataforma(): void
    {
        $admin = Usuario::create([
            'nombre' => 'Admin',
            'correo' => 'admin@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000003',
            'tipo_cuenta' => TipoCuenta::Administrador,
        ]);

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/proveedor/tablero')->assertStatus(403);
    }

    public function test_tablero_proveedor_permite_administrativo_y_retorna_estructura(): void
    {
        Sanctum::actingAs($this->crearProveedorAdmin());

        $resp = $this->getJson('/api/v1/proveedor/tablero');
        $resp->assertOk()
            ->assertJsonStructure([
                'kpis' => [
                    'mercado_visible',
                    'pendientes_sin_cotizar',
                    'cotizaciones_en_espera',
                    'participaciones_aceptadas_abiertas',
                    'participaciones_rechazadas',
                    'participaciones_vencidas',
                    'participaciones_retiradas',
                    'participaciones_en_plazo',
                    'participaciones_por_vencer_6h',
                    'cotizaciones_enviadas_activas',
                    'cotizaciones_aceptadas',
                    'cotizaciones_rechazadas',
                    'cotizaciones_descartadas',
                    'servicios_activos',
                    'servicios_sin_tecnico',
                    'servicios_en_curso',
                    'servicios_pendiente_historial',
                    'servicios_cerrados',
                    'servicios_cancelados',
                    'promedio_calificacion',
                    'calificaciones_totales',
                    'calificaciones_manuales',
                    'calificaciones_automaticas_45',
                    'calificaciones_bajas',
                    'reclamaciones_abiertas',
                    'reclamaciones_totales',
                    'marcas_totales',
                    'bloqueado',
                    'en_riesgo',
                    'vencimientos_24h',
                ],
                'cobertura_pares',
            ]);
    }
}
