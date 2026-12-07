<?php

namespace Tests\Feature\Servicios;

use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Enums\TipoPerfilCliente;
use App\Enums\TipoPerfilProveedor;
use App\Models\CategoriaServicio;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\PerfilProveedorCategoria;
use App\Models\PerfilProveedorIntencion;
use App\Models\PerfilProveedorRazon;
use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

trait ServiciosFixtures
{
    private function desactivarGeocoding(): void
    {
        config(['nexora.osm.geocoding_enabled' => false]);
    }

    private function ubicacionDemo(): array
    {
        return [
            'calle_numero' => 'Calle 1',
            'colonia' => 'Centro',
            'ciudad' => 'Tijuana',
            'estado' => 'Baja California',
            'codigo_postal' => '22000',
        ];
    }

    private function crearCliente(string $nombre = 'Ana'): Usuario
    {
        $perfil = PerfilCliente::create([
            'tipo' => TipoPerfilCliente::Persona->value,
        ]);

        return Usuario::create([
            'nombre' => $nombre,
            'correo' => 'cli.' . Str::uuid() . '@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6641111111',
            'tipo_cuenta' => TipoCuenta::Cliente->value,
            'perfil_cliente_id' => $perfil->id,
        ]);
    }

    private function crearEmpresa(string $nombreComercial = 'Soporte Norte'): array
    {
        $perfil = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::Empresa->value,
            'nombre_comercial' => $nombreComercial,
            'descripcion' => 'Redes',
        ]);

        $admin = Usuario::create([
            'nombre' => 'Luis',
            'correo' => 'emp.' . Str::uuid() . '@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6642222222',
            'tipo_cuenta' => TipoCuenta::Empresa->value,
            'funcion' => FuncionProveedor::Administrativo->value,
            'perfil_proveedor_id' => $perfil->id,
        ]);

        $tecnico = Usuario::create([
            'nombre' => 'Tino',
            'correo' => 'tec.' . Str::uuid() . '@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6643333333',
            'tipo_cuenta' => TipoCuenta::Empresa->value,
            'funcion' => FuncionProveedor::Tecnico->value,
            'perfil_proveedor_id' => $perfil->id,
        ]);

        return [$admin, $tecnico];
    }

    private function crearNegocio(string $nombreComercial = 'Taller'): Usuario
    {
        $perfil = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::Persona->value,
            'nombre_comercial' => $nombreComercial,
            'descripcion' => 'campo',
        ]);

        return Usuario::create([
            'nombre' => 'Nora',
            'correo' => 'neg.' . Str::uuid() . '@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6644444444',
            'tipo_cuenta' => TipoCuenta::Negocio->value,
            'funcion' => FuncionProveedor::AdministrativoCampo->value,
            'perfil_proveedor_id' => $perfil->id,
        ]);
    }

    private function crearAdminPlataforma(): Usuario
    {
        return Usuario::create([
            'nombre' => 'Admin',
            'correo' => 'adm.' . Str::uuid() . '@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000001',
            'tipo_cuenta' => TipoCuenta::Administrador->value,
        ]);
    }

    private function crearCategoria(string $nombre = 'Redes'): CategoriaServicio
    {
        return CategoriaServicio::create(['nombre' => $nombre]);
    }

    private function vincularCobertura(string $perfilProveedorId, string $categoriaId, array $pares): void
    {
        PerfilProveedorCategoria::create([
            'perfil_proveedor_id' => $perfilProveedorId,
            'categoria_id' => $categoriaId,
        ]);
        $intenciones = array_unique(array_map(fn ($par) => $par[0], $pares));
        foreach ($intenciones as $intencion) {
            PerfilProveedorIntencion::create([
                'perfil_proveedor_id' => $perfilProveedorId,
                'intencion' => $intencion,
            ]);
        }
        foreach ($pares as [$intencion, $codigo]) {
            PerfilProveedorRazon::create([
                'perfil_proveedor_id' => $perfilProveedorId,
                'intencion' => $intencion,
                'razon' => $codigo,
            ]);
        }
    }

    private function crearServicioViaApi(
        Usuario $cliente,
        Usuario $proveedor,
        CategoriaServicio $categoria,
        string $costo = '1000.00',
        string $intencion = 'arreglar',
        string $sintoma = 'sin_internet',
    ): array {
        $this->vincularCobertura($proveedor->perfil_proveedor_id, $categoria->id, [[$intencion, $sintoma]]);

        $solResp = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Equipo sin red',
            'descripcion' => 'No conecta',
            'categoria_id' => $categoria->id,
            'intencion' => $intencion,
            'sintoma' => $sintoma,
            'ubicacion' => $this->ubicacionDemo(),
        ]);
        $solResp->assertCreated();
        $solicitudId = $solResp->json('id');

        $this->actingAs($proveedor, 'sanctum')
            ->postJson("/api/v1/solicitudes/{$solicitudId}/aceptar")
            ->assertOk();

        $cotResp = $this->actingAs($proveedor, 'sanctum')
            ->postJson("/api/v1/solicitudes/{$solicitudId}/cotizar", [
                'descripcion' => 'Cableado',
                'costo_mxn' => $costo,
                'condiciones' => '24 h',
            ]);
        $cotResp->assertCreated();
        $cotizacionId = $cotResp->json('id');

        $srvResp = $this->actingAs($cliente, 'sanctum')
            ->postJson("/api/v1/cotizaciones/{$cotizacionId}/elegir");
        $srvResp->assertOk();

        return [$solicitudId, $cotizacionId, $srvResp->json('id')];
    }
}
