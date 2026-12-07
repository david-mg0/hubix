<?php

namespace App\Services\Cuentas;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoEquipoComputo;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoReclamacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Enums\TipoHistorial;
use App\Models\Cotizacion;
use App\Models\EquipoComputo;
use App\Models\HistorialServicio;
use App\Models\Participacion;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Reclamacion;
use App\Models\Sancion;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\SolicitudEquipo;
use App\Models\TokenRecuperacion;
use App\Models\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UsuariosService
{
    public const INFORME_BAJA_PERFIL = 'Este servicio fue cancelado y no se tiene datos precisos. Los cambios son desconocidos.';

    public function __construct(
        private readonly MarcasService $marcasService,
    ) {}

    public function listarUsuarios(): array
    {
        $usuarios = Usuario::all();
        $clientes = PerfilCliente::all()->keyBy('id');
        $proveedores = PerfilProveedor::all()->keyBy('id');

        $filas = $usuarios->map(fn (Usuario $u) => $this->fila($u, $clientes, $proveedores))->all();

        usort($filas, function (array $a, array $b) {
            $cmp = strcmp($a['tipo_cuenta'], $b['tipo_cuenta']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp(mb_strtolower($a['nombre']), mb_strtolower($b['nombre']));
        });

        return $filas;
    }

    public function detalleUsuario(string $usuarioId): array
    {
        $usuario = $this->usuario($usuarioId);
        $clientes = PerfilCliente::all()->keyBy('id');
        $proveedores = PerfilProveedor::all()->keyBy('id');

        $base = $this->fila($usuario, $clientes, $proveedores);
        $marcas = $this->marcasService->marcasDelUsuario($usuario)
            ->map(fn (Sancion $m) => $this->marcaOut($m))
            ->values()
            ->all();

        $base['marcas'] = $marcas;

        return $base;
    }

    public function editarCuenta(string $usuarioId, array $datos): array
    {
        $usuario = $this->usuario($usuarioId);

        if ($datos['correo'] !== $usuario->correo) {
            if (Usuario::where('correo', $datos['correo'])->exists()) {
                abort(409, 'El correo ya está registrado');
            }
        }

        if (isset($datos['funcion']) && $datos['funcion'] !== null) {
            if ($usuario->tipo_cuenta === TipoCuenta::Negocio) {
                abort(422, 'La función de un negocio es administrativo de campo');
            }
            if (! in_array($usuario->tipo_cuenta, [TipoCuenta::Proveedor, TipoCuenta::Empresa], true)) {
                abort(422, 'Solo un usuario de empresa tiene función');
            }
            if ($datos['funcion'] === FuncionProveedor::AdministrativoCampo->value) {
                abort(422, 'administrativo_campo solo aplica a negocio');
            }
            $usuario->funcion = $datos['funcion'];
        }

        $usuario->nombre = $datos['nombre'];
        $usuario->correo = $datos['correo'];
        $usuario->telefono = $datos['telefono'];
        if (! empty($datos['contrasena'])) {
            $usuario->contrasena_hash = Hash::make($datos['contrasena']);
        }
        $usuario->save();

        return $this->detalleUsuario($usuario->id);
    }

    public function registrarMarca(string $usuarioId, array $datos): array
    {
        $usuario = $this->usuario($usuarioId);
        $this->marcasService->aplicarMarca($usuario, $datos);

        return $this->detalleUsuario($usuario->id);
    }

    public function desbloquearPerfil(string $usuarioId): array
    {
        $usuario = $this->usuario($usuarioId);
        if ($usuario->tipo_cuenta === TipoCuenta::Administrador) {
            abort(422, 'El desbloqueo aplica a un perfil cliente o proveedor');
        }

        $perfil = $this->marcasService->perfilLigado($usuario);
        if (! $perfil->bloqueado) {
            abort(409, 'El perfil no está bloqueado');
        }

        $perfil->bloqueado = false;
        $perfil->save();

        return $this->detalleUsuario($usuario->id);
    }

    public function procesarBajaPerfil(string $usuarioId): array
    {
        $usuario = $this->usuario($usuarioId);
        if ($usuario->tipo_cuenta === TipoCuenta::Administrador || ! $this->tienePerfil($usuario)) {
            abort(422, 'La baja de perfil aplica a un perfil cliente o proveedor');
        }

        $cuentas = $this->cuentasDelPerfil($usuario);
        $ancla = EmpresaUsuariosService::primeraCuenta($cuentas);
        if ($ancla->baja_procesada_en !== null) {
            abort(409, 'La baja de perfil ya fue procesada');
        }

        $ningunaSolicitada = $cuentas->every(fn (Usuario $c) => $c->baja_solicitada_en === null);
        if ($ningunaSolicitada) {
            abort(409, 'No hay un pedido de baja de perfil');
        }

        DB::transaction(function () use ($usuario, $cuentas) {
            $this->aplicarEfectosAlProcesarBaja($usuario);

            $ahora = now();
            $ids = $cuentas->pluck('id')->all();

            foreach ($cuentas as $cuenta) {
                $cuenta->baja_procesada_en = $ahora;
                $cuenta->contrasena_hash = Hash::make(Str::random(32));
                $cuenta->save();
            }

            TokenRecuperacion::whereIn('usuario_id', $ids)->update(['usado' => true]);
        });

        return $this->detalleUsuario($usuario->id);
    }

    private function tienePerfil(Usuario $usuario): bool
    {
        return $usuario->perfil_cliente_id !== null || $usuario->perfil_proveedor_id !== null;
    }

    private function cuentasDelPerfil(Usuario $usuario): Collection
    {
        if ($usuario->perfil_cliente_id !== null) {
            return Usuario::where('perfil_cliente_id', $usuario->perfil_cliente_id)->get();
        }
        if ($usuario->perfil_proveedor_id !== null) {
            return Usuario::where('perfil_proveedor_id', $usuario->perfil_proveedor_id)->get();
        }

        return collect([$usuario]);
    }

    private function esEmpresa(Usuario $usuario): bool
    {
        return in_array($usuario->tipo_cuenta, [TipoCuenta::Proveedor, TipoCuenta::Empresa], true);
    }

    private function aplicarEfectosAlProcesarBaja(Usuario $usuario): void
    {
        $solicitudes = Solicitud::all()->keyBy('id');
        $servicios = Servicio::all();
        $participaciones = Participacion::all();
        $cotizaciones = Cotizacion::all();
        $informes = HistorialServicio::all()->keyBy('servicio_id');
        $reclamaciones = Reclamacion::all();

        $delPerfil = $this->serviciosDelPerfil($usuario, $solicitudes, $servicios);
        $idsServicios = $delPerfil->pluck('id')->all();

        foreach ($delPerfil as $servicio) {
            $this->cancelarServicioActivo($servicio, $usuario, $informes, $solicitudes, $participaciones, $cotizaciones);
        }

        if ($usuario->tipo_cuenta === TipoCuenta::Cliente && $usuario->perfil_cliente_id !== null) {
            foreach ($solicitudes as $solicitud) {
                if ($solicitud->perfil_cliente_id !== $usuario->perfil_cliente_id) {
                    continue;
                }
                if ($solicitud->estado === EstadoSolicitud::Abierta) {
                    $this->marcarSolicitudCancelada($solicitud, $participaciones, $cotizaciones);
                }
            }
        }

        if ($this->esEmpresa($usuario) && $usuario->perfil_proveedor_id !== null) {
            foreach ($cotizaciones as $cotizacion) {
                if ($cotizacion->perfil_proveedor_id !== $usuario->perfil_proveedor_id) {
                    continue;
                }
                if ($cotizacion->estado === EstadoCotizacion::Enviada) {
                    $cotizacion->estado = EstadoCotizacion::Descartada->value;
                    $cotizacion->save();
                }
            }
        }

        foreach ($reclamaciones as $reclamacion) {
            if (! in_array($reclamacion->servicio_id, $idsServicios, true)) {
                continue;
            }
            if ($reclamacion->estado !== EstadoReclamacion::Abierta) {
                continue;
            }
            $reclamacion->estado = EstadoReclamacion::Cerrada->value;
            $reclamacion->cerrada_en = now();
            $reclamacion->save();
        }

        if ($usuario->tipo_cuenta === TipoCuenta::Cliente && $usuario->perfil_cliente_id !== null) {
            foreach ($solicitudes as $solicitud) {
                if ($solicitud->perfil_cliente_id !== $usuario->perfil_cliente_id) {
                    continue;
                }
                if (in_array($solicitud->estado, [EstadoSolicitud::Cancelada, EstadoSolicitud::Cerrada], true)) {
                    $this->liberarEquiposDeSolicitud($solicitud->id);
                }
            }
        }
    }

    private function serviciosDelPerfil(Usuario $usuario, Collection $solicitudes, Collection $servicios): Collection
    {
        if ($usuario->perfil_cliente_id !== null) {
            $ids = $solicitudes
                ->filter(fn (Solicitud $s) => $s->perfil_cliente_id === $usuario->perfil_cliente_id)
                ->pluck('id')
                ->all();

            return $servicios->filter(fn (Servicio $s) => in_array($s->solicitud_id, $ids, true));
        }
        if ($usuario->perfil_proveedor_id !== null) {
            return $servicios->filter(fn (Servicio $s) => $s->perfil_proveedor_id === $usuario->perfil_proveedor_id);
        }

        return collect();
    }

    private function cancelarServicioActivo(
        Servicio $servicio,
        Usuario $usuario,
        Collection $informes,
        Collection $solicitudes,
        Collection $participaciones,
        Collection $cotizaciones,
    ): void {
        if (in_array($servicio->estado, [EstadoServicio::Pendiente, EstadoServicio::EnCurso], true)) {
            $servicio->estado = EstadoServicio::Cancelado->value;
            $servicio->save();
            $this->cancelarSolicitudDelServicio($servicio->solicitud_id, $solicitudes, $participaciones, $cotizaciones);

            return;
        }

        if ($servicio->estado !== EstadoServicio::PendienteHistorial) {
            return;
        }

        if (! $informes->has($servicio->id)) {
            $tecnicoId = $usuario->tipo_cuenta === TipoCuenta::Negocio
                ? $usuario->id
                : ($servicio->tecnico_usuario_id ?? $usuario->id);

            HistorialServicio::create([
                'servicio_id' => $servicio->id,
                'tecnico_usuario_id' => $tecnicoId,
                'descripcion' => self::INFORME_BAJA_PERFIL,
                'tipo' => TipoHistorial::OtroServicio->value,
                'fecha' => now(),
            ]);
        }

        $servicio->estado = EstadoServicio::Cancelado->value;
        $servicio->save();
        $this->cancelarSolicitudDelServicio($servicio->solicitud_id, $solicitudes, $participaciones, $cotizaciones);
    }

    private function cancelarSolicitudDelServicio(
        string $solicitudId,
        Collection $solicitudes,
        Collection $participaciones,
        Collection $cotizaciones,
    ): void {
        $solicitud = $solicitudes->get($solicitudId);
        if ($solicitud === null || $solicitud->estado !== EstadoSolicitud::Asignada) {
            return;
        }
        $this->marcarSolicitudCancelada($solicitud, $participaciones, $cotizaciones);
    }

    private function marcarSolicitudCancelada(
        Solicitud $solicitud,
        Collection $participaciones,
        Collection $cotizaciones,
    ): void {
        $solicitud->estado = EstadoSolicitud::Cancelada->value;
        $solicitud->save();

        foreach ($participaciones as $participacion) {
            if ($participacion->solicitud_id !== $solicitud->id) {
                continue;
            }
            if (in_array($participacion->estado, [EstadoParticipacion::Pendiente, EstadoParticipacion::Aceptada], true)) {
                $participacion->estado = EstadoParticipacion::Retirada->value;
                $participacion->save();
            }
        }

        foreach ($cotizaciones as $cotizacion) {
            if ($cotizacion->solicitud_id !== $solicitud->id) {
                continue;
            }
            if ($cotizacion->estado === EstadoCotizacion::Enviada) {
                $cotizacion->estado = EstadoCotizacion::Descartada->value;
                $cotizacion->save();
            }
        }
    }

    private function liberarEquiposDeSolicitud(string $solicitudId): void
    {
        $ids = SolicitudEquipo::where('solicitud_id', $solicitudId)
            ->pluck('equipo_id')
            ->all();

        if ($ids === []) {
            return;
        }

        EquipoComputo::whereIn('id', $ids)
            ->where('estado', EstadoEquipoComputo::EnMantenimiento->value)
            ->update(['estado' => EstadoEquipoComputo::Activo->value]);
    }

    private function marcaOut(Sancion $marca): array
    {
        return [
            'id' => $marca->id,
            'tipo' => $marca->tipo?->value ?? $marca->tipo,
            'codigo' => $marca->codigo?->value ?? $marca->codigo,
            'etiqueta' => $marca->codigo?->etiqueta() ?? '',
            'descripcion' => $marca->descripcion,
            'creada_en' => $marca->creada_en?->toIso8601String(),
        ];
    }

    private function usuario(string $usuarioId): Usuario
    {
        $usuario = Usuario::find($usuarioId);
        if ($usuario === null) {
            abort(404, 'No existe esa cuenta');
        }

        return $usuario;
    }

    private function fila(Usuario $usuario, Collection $clientes, Collection $proveedores): array
    {
        $bloqueado = false;
        $conteo = 0;
        $advertenciasCiclo = 0;
        $perfilNombre = 'Plataforma';
        $perfilTipo = null;

        if ($usuario->perfil_cliente_id !== null) {
            $perfil = $clientes->get($usuario->perfil_cliente_id);
            if ($perfil !== null) {
                $bloqueado = (bool) $perfil->bloqueado;
                $conteo = (int) $perfil->conteo_marcas;
                $advertenciasCiclo = (int) $perfil->advertencias_ciclo;
                $perfilNombre = $perfil->nombre_comercial ?: 'Persona';
                $perfilTipo = $perfil->tipo?->value ?? $perfil->tipo;
            }
        } elseif ($usuario->perfil_proveedor_id !== null) {
            $perfil = $proveedores->get($usuario->perfil_proveedor_id);
            if ($perfil !== null) {
                $bloqueado = (bool) $perfil->bloqueado;
                $conteo = (int) $perfil->conteo_marcas;
                $advertenciasCiclo = (int) $perfil->advertencias_ciclo;
                $perfilNombre = $perfil->nombre_comercial;
                $perfilTipo = $perfil->tipo?->value ?? $perfil->tipo;
            }
        }

        return [
            'id' => $usuario->id,
            'nombre' => $usuario->nombre,
            'correo' => $usuario->correo,
            'telefono' => $usuario->telefono,
            'tipo_cuenta' => $usuario->tipo_cuenta?->value ?? $usuario->tipo_cuenta,
            'funcion' => $usuario->funcion?->value ?? $usuario->funcion,
            'perfil_cliente_id' => $usuario->perfil_cliente_id,
            'perfil_proveedor_id' => $usuario->perfil_proveedor_id,
            'perfil_nombre' => $perfilNombre,
            'perfil_tipo' => $perfilTipo,
            'bloqueado' => $bloqueado,
            'conteo_marcas' => $conteo,
            'advertencias_ciclo' => $advertenciasCiclo,
            'baja_solicitada' => $usuario->baja_solicitada_en !== null,
            'baja_procesada' => $usuario->baja_procesada_en !== null,
        ];
    }
}
