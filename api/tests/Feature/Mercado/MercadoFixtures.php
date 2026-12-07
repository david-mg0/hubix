<?php

namespace Tests\Feature\Mercado;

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

trait MercadoFixtures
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

    private function crearCliente(?string $correo = null): Usuario
    {
        $perfil = PerfilCliente::create([
            'tipo' => TipoPerfilCliente::Persona->value,
        ]);

        return Usuario::create([
            'nombre' => 'Cliente Demo',
            'correo' => $correo ?? ('cli.' . Str::uuid() . '@example.com'),
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000001',
            'tipo_cuenta' => TipoCuenta::Cliente->value,
            'perfil_cliente_id' => $perfil->id,
        ]);
    }

    private function crearEmpresa(string $nombreComercial = 'Empresa Demo'): array
    {
        $perfil = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::Empresa->value,
            'nombre_comercial' => $nombreComercial,
            'descripcion' => 'Servicios TI',
        ]);

        $admin = Usuario::create([
            'nombre' => 'Admin Empresa',
            'correo' => 'emp.' . Str::uuid() . '@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000002',
            'tipo_cuenta' => TipoCuenta::Empresa->value,
            'funcion' => FuncionProveedor::Administrativo->value,
            'perfil_proveedor_id' => $perfil->id,
        ]);

        $tecnico = Usuario::create([
            'nombre' => 'Técnico Empresa',
            'correo' => 'tec.' . Str::uuid() . '@example.com',
            'contrasena_hash' => Hash::make('demo12345'),
            'telefono' => '6640000003',
            'tipo_cuenta' => TipoCuenta::Empresa->value,
            'funcion' => FuncionProveedor::Tecnico->value,
            'perfil_proveedor_id' => $perfil->id,
        ]);

        return [$admin, $tecnico];
    }

    private function crearCategoria(string $nombre = 'Redes'): CategoriaServicio
    {
        return CategoriaServicio::create(['nombre' => $nombre]);
    }

    private function vincularCobertura(string $perfilProveedorId, array $pares): void
    {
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

    private function vincularCategoria(string $perfilProveedorId, string $categoriaId): void
    {
        PerfilProveedorCategoria::create([
            'perfil_proveedor_id' => $perfilProveedorId,
            'categoria_id' => $categoriaId,
        ]);
    }
}
