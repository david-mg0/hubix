<?php

namespace App\Services\Cuentas;

use App\Enums\EstadoServicio;
use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Models\Servicio;
use App\Models\Usuario;
use App\Services\Compartido\PerfilesHelper;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class EmpresaUsuariosService
{
    public const ESTADOS_SERVICIO_ACTIVO = [
        EstadoServicio::Pendiente->value,
        EstadoServicio::EnCurso->value,
        EstadoServicio::PendienteHistorial->value,
    ];

    public static function primeraCuenta(Collection $cuentas): Usuario
    {
        return $cuentas->sort(function (Usuario $a, Usuario $b) {
            $aNulo = $a->creado_en === null ? 1 : 0;
            $bNulo = $b->creado_en === null ? 1 : 0;
            if ($aNulo !== $bNulo) {
                return $aNulo <=> $bNulo;
            }
            $aFecha = $a->creado_en?->format('Y-m-d H:i:s.u') ?? '';
            $bFecha = $b->creado_en?->format('Y-m-d H:i:s.u') ?? '';
            if ($aFecha !== $bFecha) {
                return strcmp($aFecha, $bFecha);
            }

            return strcmp((string) $a->id, (string) $b->id);
        })->first();
    }

    public function listarUsuariosEmpresa(Usuario $actor): array
    {
        $perfilId = PerfilesHelper::exigirAdministrativoEmpresa($actor);
        $cuentas = $this->cuentas($perfilId);
        $primera = self::primeraCuenta($cuentas);

        $ordenadas = $cuentas->sort(function (Usuario $a, Usuario $b) {
            $aNulo = $a->creado_en === null ? 1 : 0;
            $bNulo = $b->creado_en === null ? 1 : 0;
            if ($aNulo !== $bNulo) {
                return $aNulo <=> $bNulo;
            }
            $aFecha = $a->creado_en?->format('Y-m-d H:i:s.u') ?? '';
            $bFecha = $b->creado_en?->format('Y-m-d H:i:s.u') ?? '';
            if ($aFecha !== $bFecha) {
                return strcmp($aFecha, $bFecha);
            }

            return strcmp(mb_strtolower($a->nombre), mb_strtolower($b->nombre));
        })->values();

        return $ordenadas->map(fn (Usuario $u) => $this->out($u, $primera->id))->all();
    }

    public function altaExtra(Usuario $actor, array $datos): array
    {
        $perfilId = PerfilesHelper::exigirAdministrativoEmpresa($actor);
        $correo = mb_strtolower(trim($datos['correo']));

        if (Usuario::where('correo', $correo)->exists()) {
            abort(409, 'El correo ya está registrado');
        }

        $funcion = $datos['funcion'] === 'administrativo'
            ? FuncionProveedor::Administrativo->value
            : FuncionProveedor::Tecnico->value;

        try {
            $extra = Usuario::create([
                'nombre' => trim($datos['nombre']),
                'correo' => $correo,
                'contrasena_hash' => Hash::make($datos['contrasena']),
                'telefono' => $datos['telefono'],
                'tipo_cuenta' => TipoCuenta::Empresa->value,
                'funcion' => $funcion,
                'perfil_proveedor_id' => $perfilId,
                'creado_en' => now(),
            ]);
        } catch (QueryException $e) {
            if (in_array($e->getCode(), ['23505', '23000'], true)) {
                abort(409, 'El correo ya está registrado');
            }
            throw $e;
        }

        $primera = self::primeraCuenta($this->cuentas($perfilId));

        return $this->out($extra, $primera->id);
    }

    public function bajaUsuarioExtra(Usuario $actor, string $usuarioId, array $datos): array
    {
        $perfilId = PerfilesHelper::exigirAdministrativoEmpresa($actor);
        $cuentas = $this->cuentas($perfilId);
        $primera = self::primeraCuenta($cuentas);

        /** @var Usuario|null $objetivo */
        $objetivo = $cuentas->firstWhere('id', $usuarioId);
        if ($objetivo === null) {
            abort(404, 'No existe ese usuario en la empresa');
        }
        if ($objetivo->id === $primera->id) {
            abort(409, 'La primera cuenta del alta no se da de baja como usuario');
        }
        if (! PerfilesHelper::cuentaActiva($objetivo)) {
            abort(409, 'Ese usuario ya está de baja');
        }

        DB::transaction(function () use ($perfilId, $cuentas, $objetivo, $datos) {
            if ($objetivo->funcion === FuncionProveedor::Tecnico) {
                $activos = $this->serviciosActivosDelTecnico($perfilId, $objetivo->id);
                if ($activos->isNotEmpty()) {
                    $reemplazoId = $datos['tecnico_reemplazo_id'] ?? null;
                    if ($reemplazoId === null) {
                        abort(409, 'Hay que reasignar el técnico de los servicios activos en el mismo acto');
                    }
                    /** @var Usuario|null $reemplazo */
                    $reemplazo = $cuentas->firstWhere('id', $reemplazoId);
                    if (
                        $reemplazo === null
                        || ! PerfilesHelper::cuentaActiva($reemplazo)
                        || $reemplazo->funcion !== FuncionProveedor::Tecnico
                        || $reemplazo->id === $objetivo->id
                    ) {
                        abort(422, 'El reemplazo debe ser otro técnico activo del mismo perfil');
                    }

                    $this->reasignarTecnicoServicios($perfilId, $objetivo->id, $reemplazo->id);
                }
            }

            $objetivo->baja_procesada_en = now();
            $objetivo->contrasena_hash = Hash::make(Str::random(32));
            $objetivo->save();
        });

        return $this->out($objetivo, $primera->id);
    }

    public function reasignarTecnicoServicios(
        string $perfilProveedorId,
        string $deUsuarioId,
        string $aUsuarioId,
    ): int {
        return Servicio::where('perfil_proveedor_id', $perfilProveedorId)
            ->where('tecnico_usuario_id', $deUsuarioId)
            ->whereIn('estado', self::ESTADOS_SERVICIO_ACTIVO)
            ->update(['tecnico_usuario_id' => $aUsuarioId]);
    }

    public function serviciosActivosDelTecnico(string $perfilProveedorId, string $tecnicoId): Collection
    {
        return Servicio::where('perfil_proveedor_id', $perfilProveedorId)
            ->where('tecnico_usuario_id', $tecnicoId)
            ->whereIn('estado', self::ESTADOS_SERVICIO_ACTIVO)
            ->get();
    }

    private function cuentas(string $perfilId): Collection
    {
        return Usuario::where('perfil_proveedor_id', $perfilId)->get();
    }

    private function out(Usuario $usuario, string $primeraId): array
    {
        return [
            'id' => $usuario->id,
            'nombre' => $usuario->nombre,
            'correo' => $usuario->correo,
            'telefono' => $usuario->telefono,
            'tipo_cuenta' => $usuario->tipo_cuenta?->value ?? $usuario->tipo_cuenta,
            'funcion' => $usuario->funcion?->value ?? $usuario->funcion,
            'primera' => $usuario->id === $primeraId,
            'baja_procesada' => $usuario->baja_procesada_en !== null,
        ];
    }
}
