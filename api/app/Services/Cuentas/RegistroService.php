<?php

namespace App\Services\Cuentas;

use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Ubicacion;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RegistroService
{
    private const SOLO_ADMIN = 'Solo el administrador de plataforma puede registrar clientes y proveedores';
    private const NO_PIDE_BAJA = 'Solo el usuario del perfil cliente, un administrativo de una empresa o el administrativo de campo de un negocio pueden pedir la baja de perfil';

    public function __construct(
        private readonly CoberturaProveedorService $coberturaService,
    ) {}

    public function registrarCliente(array $datos, Usuario $administrador): Usuario
    {
        $this->exigirAdministrador($administrador);
        $this->correoLibre($datos['correo']);

        try {
            return DB::transaction(function () use ($datos) {
                $perfil = PerfilCliente::create([
                    'tipo' => $datos['tipo'],
                    'nombre_comercial' => $datos['nombre_comercial'] ?? null,
                    'creado_en' => now(),
                ]);

                if (! empty($datos['ubicacion'])) {
                    $ubicacion = $this->crearUbicacion($datos['ubicacion'], perfilClienteId: $perfil->id);
                    $this->intentarGeocodificar($ubicacion);
                }

                return Usuario::create([
                    'nombre' => $datos['nombre'],
                    'correo' => $datos['correo'],
                    'contrasena_hash' => Hash::make($datos['contrasena']),
                    'telefono' => $datos['telefono'],
                    'tipo_cuenta' => TipoCuenta::Cliente->value,
                    'perfil_cliente_id' => $perfil->id,
                    'creado_en' => now(),
                ]);
            });
        } catch (QueryException $e) {
            if ($this->esViolacionUnica($e)) {
                abort(409, 'El correo ya está registrado');
            }
            throw $e;
        }
    }

    public function registrarProveedor(array $datos, Usuario $administrador): Usuario
    {
        $this->exigirAdministrador($administrador);
        $this->correoLibre($datos['correo']);

        try {
            return DB::transaction(function () use ($datos) {
                $perfil = PerfilProveedor::create([
                    'tipo' => $datos['tipo'],
                    'nombre_comercial' => $datos['nombre_comercial'],
                    'descripcion' => $datos['descripcion'],
                    'creado_en' => now(),
                ]);

                if (! empty($datos['ubicacion'])) {
                    $ubicacion = $this->crearUbicacion($datos['ubicacion'], perfilProveedorId: $perfil->id);
                    $this->intentarGeocodificar($ubicacion);
                }

                $this->coberturaService->guardarCobertura($perfil->id, $datos['cobertura']);

                if (($datos['tipo_cuenta'] ?? 'empresa') === 'negocio') {
                    $tipo = TipoCuenta::Negocio->value;
                    $funcion = FuncionProveedor::AdministrativoCampo->value;
                } else {
                    $tipo = TipoCuenta::Empresa->value;
                    $funcion = FuncionProveedor::Administrativo->value;
                }

                return Usuario::create([
                    'nombre' => $datos['nombre'],
                    'correo' => $datos['correo'],
                    'contrasena_hash' => Hash::make($datos['contrasena']),
                    'telefono' => $datos['telefono'],
                    'tipo_cuenta' => $tipo,
                    'funcion' => $funcion,
                    'perfil_proveedor_id' => $perfil->id,
                    'creado_en' => now(),
                ]);
            });
        } catch (QueryException $e) {
            if ($this->esViolacionUnica($e)) {
                abort(409, 'El correo ya está registrado');
            }
            throw $e;
        }
    }

    public function registrarAdministrador(array $datos, Usuario $administrador): Usuario
    {
        $this->exigirAdministrador($administrador);
        $this->correoLibre($datos['correo']);

        try {
            return Usuario::create([
                'nombre' => $datos['nombre'],
                'correo' => $datos['correo'],
                'contrasena_hash' => Hash::make($datos['contrasena']),
                'telefono' => $datos['telefono'],
                'tipo_cuenta' => TipoCuenta::Administrador->value,
                'creado_en' => now(),
            ]);
        } catch (QueryException $e) {
            if ($this->esViolacionUnica($e)) {
                abort(409, 'El correo ya está registrado');
            }
            throw $e;
        }
    }

    public function puedePedirBajaPerfil(Usuario $usuario): bool
    {
        if ($usuario->tipo_cuenta === TipoCuenta::Cliente) {
            return true;
        }
        if (in_array($usuario->tipo_cuenta, [TipoCuenta::Proveedor, TipoCuenta::Empresa], true)
            && $usuario->funcion === FuncionProveedor::Administrativo) {
            return true;
        }
        if ($usuario->tipo_cuenta === TipoCuenta::Negocio
            && $usuario->funcion === FuncionProveedor::AdministrativoCampo) {
            return true;
        }

        return false;
    }

    public function marcarBaja(Usuario $usuario): void
    {
        if (! $this->puedePedirBajaPerfil($usuario)) {
            abort(403, self::NO_PIDE_BAJA);
        }
        if ($usuario->baja_solicitada_en === null) {
            $usuario->baja_solicitada_en = now();
            $usuario->save();
        }
    }

    private function exigirAdministrador(Usuario $usuario): void
    {
        if ($usuario->tipo_cuenta !== TipoCuenta::Administrador) {
            abort(403, self::SOLO_ADMIN);
        }
    }

    private function correoLibre(string $correo): void
    {
        if (Usuario::where('correo', $correo)->exists()) {
            abort(409, 'El correo ya está registrado');
        }
    }

    private function crearUbicacion(
        array $datos,
        ?string $perfilClienteId = null,
        ?string $perfilProveedorId = null,
    ): Ubicacion {
        return Ubicacion::create([
            'calle_numero' => $datos['calle_numero'],
            'colonia' => $datos['colonia'],
            'ciudad' => $datos['ciudad'],
            'estado' => $datos['estado'],
            'codigo_postal' => $datos['codigo_postal'],
            'perfil_cliente_id' => $perfilClienteId,
            'perfil_proveedor_id' => $perfilProveedorId,
        ]);
    }

    private function intentarGeocodificar(Ubicacion $ubicacion): void
    {
        if (! config('nexora.osm.geocoding_enabled', false)) {
            return;
        }

        try {
            $q = implode(', ', [
                $ubicacion->calle_numero,
                $ubicacion->colonia,
                $ubicacion->ciudad,
                $ubicacion->estado,
                $ubicacion->codigo_postal,
                'México',
            ]);
            $url = (string) config('nexora.osm.nominatim_url');
            $ua = (string) config('nexora.osm.user_agent', 'Nexora/0.1');

            $resp = Http::timeout(4)
                ->withHeaders(['User-Agent' => $ua])
                ->get($url, [
                    'q' => $q,
                    'format' => 'json',
                    'limit' => 1,
                ]);

            if ($resp->ok()) {
                $items = $resp->json();
                if (is_array($items) && isset($items[0]['lat'], $items[0]['lon'])) {
                    $ubicacion->latitud = (float) $items[0]['lat'];
                    $ubicacion->longitud = (float) $items[0]['lon'];
                    $ubicacion->save();
                }
            }
        } catch (\Throwable $e) {
            Log::info("OSM omitido al persistir ubicación: {$e->getMessage()}");
        }
    }

    private function esViolacionUnica(QueryException $e): bool
    {
        return in_array($e->getCode(), ['23505', '23000'], true);
    }
}
