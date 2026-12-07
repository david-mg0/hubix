<?php

namespace Database\Seeders;

use App\Enums\EstadoEquipoComputo;
use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Enums\TipoEquipoComputo;
use App\Enums\TipoPerfilCliente;
use App\Enums\TipoPerfilProveedor;
use App\Models\EquipoComputo;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Ubicacion;
use App\Models\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class UsuariosDemoSeeder extends Seeder
{
    public function run(): void
    {
        $catalogo = SeedSupport::cargarCatalogo();
        $passwordHash = Hash::make(SeedSupport::DEMO_CONTRASENA);
        $this->seedFromCatalog($catalogo, $passwordHash);
    }

    /**
     * @param  array<string, mixed>  $catalogo
     * @return array{
     *     cuentas: array<int, array{lugar: string, nombre: string, correo: string, contrasena: string}>,
     *     porCorreo: array<string, Usuario>
     * }
     */
    public function seedFromCatalog(array $catalogo, string $passwordHash): array
    {
        $cuentas = [];
        $porCorreo = [];
        $lugares = $catalogo['LUGARES'];
        $coberturaPorCorreo = $catalogo['COBERTURA_PROVEEDOR'];
        $fichasEquipo = $catalogo['FICHAS_EQUIPO'];
        $equiposPorCorreo = $catalogo['EQUIPOS_POR_CORREO'];

        foreach ($catalogo['ADMINS'] as $item) {
            $usuario = $this->asegurarAdmin($item, $passwordHash);
            $porCorreo[$item['correo']] = $usuario;
            $cuentas[] = [
                'lugar' => 'administrador',
                'nombre' => $item['nombre'],
                'correo' => $item['correo'],
                'contrasena' => SeedSupport::DEMO_CONTRASENA,
            ];
        }

        foreach ($catalogo['CLIENTES'] as $item) {
            $lugar = $lugares[$item['lugar']];
            $ubi = SeedSupport::parsearUbicacion($lugar['ubi']);
            $coords = $lugar['coords'];

            $usuario = $this->asegurarCliente($item, $ubi, $coords, $passwordHash);
            $porCorreo[$item['correo']] = $usuario;
            $cuentas[] = [
                'lugar' => 'cliente',
                'nombre' => $item['nombre'],
                'correo' => $item['correo'],
                'contrasena' => SeedSupport::DEMO_CONTRASENA,
            ];

            $this->asegurarEquipos(
                $usuario,
                $equiposPorCorreo[$item['correo']] ?? [],
                $fichasEquipo,
            );
        }

        foreach ($catalogo['PROVEEDORES'] as $item) {
            $correo = $item['correo'];
            $lugar = $lugares[$item['lugar']];
            $ubi = SeedSupport::parsearUbicacion($lugar['ubi']);
            $coords = $lugar['coords'];
            $cobertura = $coberturaPorCorreo[$correo] ?? null;

            if ($cobertura === null) {
                throw new RuntimeException("Falta COBERTURA_PROVEEDOR para {$correo}");
            }

            $usuario = $this->asegurarProveedor($item, $ubi, $coords, $cobertura, $passwordHash);
            $porCorreo[$correo] = $usuario;
            $cuentas[] = [
                'lugar' => $item['tipo_cuenta'] === 'negocio' ? 'negocio' : 'empresa',
                'nombre' => $item['nombre'],
                'correo' => $correo,
                'contrasena' => SeedSupport::DEMO_CONTRASENA,
            ];
        }

        foreach ($catalogo['STAFF'] as $item) {
            $empresa = $porCorreo[$item['empresa']];
            $funcion = FuncionProveedor::from($item['funcion']);
            $etiqueta = $funcion === FuncionProveedor::Tecnico ? 'técnico' : 'administrativo';

            $usuario = $this->asegurarStaff($item, $empresa, $funcion, $passwordHash);
            $porCorreo[$item['correo']] = $usuario;
            $cuentas[] = [
                'lugar' => "empresa · {$etiqueta}",
                'nombre' => $item['nombre'],
                'correo' => $item['correo'],
                'contrasena' => SeedSupport::DEMO_CONTRASENA,
            ];
        }

        return [
            'cuentas' => $cuentas,
            'porCorreo' => $porCorreo,
        ];
    }

    /**
     * @param  array{nombre: string, correo: string, telefono: string}  $item
     */
    private function asegurarAdmin(array $item, string $passwordHash): Usuario
    {
        $existente = Usuario::where('correo', $item['correo'])->first();
        if ($existente !== null) {
            return $existente;
        }

        return Usuario::create([
            'nombre' => $item['nombre'],
            'correo' => $item['correo'],
            'contrasena_hash' => $passwordHash,
            'telefono' => $item['telefono'],
            'tipo_cuenta' => TipoCuenta::Administrador,
            'creado_en' => now('UTC'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array{calle_numero: string, colonia: string, ciudad: string, estado: string, codigo_postal: string}  $ubi
     * @param  array{0: float, 1: float}  $coords
     */
    private function asegurarCliente(array $item, array $ubi, array $coords, string $passwordHash): Usuario
    {
        $existente = Usuario::where('correo', $item['correo'])->first();
        if ($existente !== null) {
            $this->asegurarCoords('perfil_cliente_id', $existente->perfil_cliente_id, $coords);

            return $existente;
        }

        $perfil = PerfilCliente::create([
            'tipo' => TipoPerfilCliente::from($item['tipo']),
            'nombre_comercial' => $item['nombre_comercial'] ?? null,
            'creado_en' => now('UTC'),
        ]);

        Ubicacion::create([
            'calle_numero' => $ubi['calle_numero'],
            'colonia' => $ubi['colonia'],
            'ciudad' => $ubi['ciudad'],
            'estado' => $ubi['estado'],
            'codigo_postal' => $ubi['codigo_postal'],
            'perfil_cliente_id' => $perfil->id,
            'latitud' => $coords[0],
            'longitud' => $coords[1],
        ]);

        return Usuario::create([
            'nombre' => $item['nombre'],
            'correo' => $item['correo'],
            'contrasena_hash' => $passwordHash,
            'telefono' => $item['telefono'],
            'tipo_cuenta' => TipoCuenta::Cliente,
            'perfil_cliente_id' => $perfil->id,
            'creado_en' => now('UTC'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array{calle_numero: string, colonia: string, ciudad: string, estado: string, codigo_postal: string}  $ubi
     * @param  array{0: float, 1: float}  $coords
     * @param  array{intenciones: array<int, string>, razones: array<int, array{0: string, 1: string}>}  $cobertura
     */
    private function asegurarProveedor(
        array $item,
        array $ubi,
        array $coords,
        array $cobertura,
        string $passwordHash,
    ): Usuario {
        $esNegocio = $item['tipo_cuenta'] === 'negocio';
        $tipoCuenta = $esNegocio ? TipoCuenta::Negocio : TipoCuenta::Empresa;
        $funcion = $esNegocio ? FuncionProveedor::AdministrativoCampo : FuncionProveedor::Administrativo;

        $existente = Usuario::where('correo', $item['correo'])->first();
        if ($existente !== null) {
            if (! $esNegocio && $existente->tipo_cuenta === TipoCuenta::Proveedor) {
                $existente->tipo_cuenta = TipoCuenta::Empresa;
                $existente->save();
            }

            if ($existente->perfil_proveedor_id === null) {
                throw new RuntimeException("El proveedor {$item['correo']} no tiene perfil_proveedor_id.");
            }

            SeedSupport::guardarCoberturaProveedor($existente->perfil_proveedor_id, $cobertura);
            $this->asegurarCoords('perfil_proveedor_id', $existente->perfil_proveedor_id, $coords);

            return $existente;
        }

        $perfil = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::from($item['tipo']),
            'nombre_comercial' => $item['nombre_comercial'],
            'descripcion' => $item['descripcion'],
            'creado_en' => now('UTC'),
        ]);

        Ubicacion::create([
            'calle_numero' => $ubi['calle_numero'],
            'colonia' => $ubi['colonia'],
            'ciudad' => $ubi['ciudad'],
            'estado' => $ubi['estado'],
            'codigo_postal' => $ubi['codigo_postal'],
            'perfil_proveedor_id' => $perfil->id,
            'latitud' => $coords[0],
            'longitud' => $coords[1],
        ]);

        SeedSupport::guardarCoberturaProveedor($perfil->id, $cobertura);

        return Usuario::create([
            'nombre' => $item['nombre'],
            'correo' => $item['correo'],
            'contrasena_hash' => $passwordHash,
            'telefono' => $item['telefono'],
            'tipo_cuenta' => $tipoCuenta,
            'funcion' => $funcion,
            'perfil_proveedor_id' => $perfil->id,
            'creado_en' => now('UTC'),
        ]);
    }

    /**
     * @param  array{nombre: string, correo: string, telefono: string}  $item
     */
    private function asegurarStaff(
        array $item,
        Usuario $empresa,
        FuncionProveedor $funcion,
        string $passwordHash,
    ): Usuario {
        $existente = Usuario::where('correo', $item['correo'])->first();
        if ($existente !== null) {
            if ($existente->tipo_cuenta === TipoCuenta::Proveedor) {
                $existente->tipo_cuenta = TipoCuenta::Empresa;
                $existente->save();
            }

            return $existente;
        }

        return Usuario::create([
            'nombre' => $item['nombre'],
            'correo' => $item['correo'],
            'contrasena_hash' => $passwordHash,
            'telefono' => $item['telefono'],
            'tipo_cuenta' => TipoCuenta::Empresa,
            'funcion' => $funcion,
            'perfil_proveedor_id' => $empresa->perfil_proveedor_id,
            'creado_en' => now('UTC'),
        ]);
    }

    /**
     * @param  array{0: float, 1: float}  $coords
     */
    private function asegurarCoords(string $columna, ?string $perfilId, array $coords): void
    {
        if ($perfilId === null) {
            return;
        }

        $ubicacion = Ubicacion::where($columna, $perfilId)->first();
        if ($ubicacion === null) {
            return;
        }

        if ($ubicacion->latitud === null || $ubicacion->longitud === null) {
            $ubicacion->latitud = $coords[0];
            $ubicacion->longitud = $coords[1];
            $ubicacion->save();
        }
    }

    /**
     * @param  array<int, string>  $nombres
     * @param  array<string, array{0: string, 1: ?string, 2: ?string}>  $fichasEquipo
     */
    private function asegurarEquipos(Usuario $cliente, array $nombres, array $fichasEquipo): void
    {
        if ($cliente->perfil_cliente_id === null) {
            return;
        }

        $existentes = EquipoComputo::where('perfil_cliente_id', $cliente->perfil_cliente_id)
            ->get()
            ->keyBy('nombre');

        foreach ($nombres as $nombre) {
            if (! isset($fichasEquipo[$nombre])) {
                throw new RuntimeException("Falta ficha de equipo: {$nombre}");
            }

            [$tipoStr, $marca, $modelo] = $fichasEquipo[$nombre];
            $tipo = TipoEquipoComputo::from($tipoStr);

            $equipo = $existentes->get($nombre);
            if ($equipo !== null) {
                $equipo->tipo = $tipo;
                $equipo->marca = $marca;
                $equipo->modelo = $modelo;
                $equipo->save();
                continue;
            }

            EquipoComputo::create([
                'perfil_cliente_id' => $cliente->perfil_cliente_id,
                'nombre' => $nombre,
                'tipo' => $tipo,
                'marca' => $marca,
                'modelo' => $modelo,
                'estado' => EstadoEquipoComputo::Activo,
            ]);
        }
    }
}
