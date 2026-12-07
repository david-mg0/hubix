<?php

namespace App\Services\Cuentas;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Models\Auditoria;
use App\Models\Cotizacion;
use App\Models\Participacion;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Services\Compartido\AuditoriaService;
use App\Services\Compartido\PerfilesHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ConversionService
{
    public const MOTIVO_SOLICITUDES_ACTIVAS = 'Hay solicitudes de servicio activas en este perfil. Ciérralas o espera a que terminen antes de pedir el cambio de tipo de cuenta.';

    private const ACCIONES_CONVERSION = [
        'conversion_solicitada',
        'conversion_autorizada',
        'conversion_rechazada',
    ];

    public function __construct(
        private readonly AuditoriaService $auditoria,
        private readonly EmpresaUsuariosService $empresaUsuarios,
    ) {}

    public function estadoPedidoConversion(Usuario $actor): array
    {
        if (! PerfilesHelper::esProveedor($actor) || ! PerfilesHelper::esLadoAdministrativo($actor)) {
            abort(403, 'Solo un administrativo o administrativo de campo pide la conversión de su perfil');
        }

        $perfilId = (string) $actor->perfil_proveedor_id;
        $pendiente = $this->pedidoPendiente($perfilId) !== null;
        $activas = $this->contarSolicitudesActivasPerfil($perfilId, $actor->perfil_cliente_id);

        $motivo = null;
        $puede = ! $pendiente && $activas === 0;
        if ($pendiente) {
            $motivo = 'Ya hay un pedido de conversión pendiente.';
        } elseif ($activas > 0) {
            $motivo = self::MOTIVO_SOLICITUDES_ACTIVAS;
        }

        return [
            'puede_pedir' => $puede,
            'motivo' => $motivo,
            'solicitudes_activas' => $activas,
            'conversion_pendiente' => $pendiente,
        ];
    }

    public function pedirConversion(Usuario $actor, array $datos): array
    {
        if (! PerfilesHelper::esProveedor($actor) || ! PerfilesHelper::esLadoAdministrativo($actor)) {
            abort(403, 'Solo un administrativo o administrativo de campo pide la conversión de su perfil');
        }

        $perfilId = (string) $actor->perfil_proveedor_id;
        $hacia = $datos['hacia'] === 'negocio' ? TipoCuenta::Negocio : TipoCuenta::Empresa;

        if ($actor->tipo_cuenta === $hacia) {
            abort(409, 'El perfil ya es de ese tipo');
        }
        if (! in_array($actor->tipo_cuenta, [TipoCuenta::Empresa, TipoCuenta::Negocio, TipoCuenta::Proveedor], true)) {
            abort(422, 'La conversión solo es empresa ↔ negocio');
        }
        if ($this->pedidoPendiente($perfilId) !== null) {
            abort(409, 'Ya hay un pedido de conversión pendiente');
        }

        $activas = $this->contarSolicitudesActivasPerfil($perfilId, $actor->perfil_cliente_id);
        if ($activas > 0) {
            abort(409, self::MOTIVO_SOLICITUDES_ACTIVAS);
        }

        $cuentas = Usuario::where('perfil_proveedor_id', $perfilId)->get();
        $primera = EmpresaUsuariosService::primeraCuenta($cuentas);
        $extras = $cuentas
            ->filter(fn (Usuario $u) => $u->id !== $primera->id && $u->baja_procesada_en === null)
            ->pluck('id')
            ->values()
            ->all();

        $detalle = 'hacia='.$hacia->value.';extras='.implode(',', $extras);

        $fila = $this->auditoria->registrarEvento(
            $actor->id,
            'conversion_solicitada',
            'perfil_proveedor',
            $perfilId,
            $detalle,
        );

        $desde = $actor->tipo_cuenta === TipoCuenta::Negocio ? TipoCuenta::Negocio : TipoCuenta::Empresa;

        return $this->out(
            perfilId: $perfilId,
            desde: $desde->value,
            hacia: $hacia->value,
            estado: 'solicitada',
            extras: $extras,
            detalle: $detalle,
            pedidoEn: $fila->creado_en?->toIso8601String(),
            actorId: $actor->id,
        );
    }

    public function listarConversiones(bool $soloPendientes = true): array
    {
        $eventos = Auditoria::where('entidad', 'perfil_proveedor')
            ->whereNotNull('entidad_id')
            ->whereIn('accion', self::ACCIONES_CONVERSION)
            ->get()
            ->groupBy('entidad_id');

        $salida = [];
        foreach ($eventos as $perfilId => $filas) {
            $ordenadas = $this->ordenarEventos($filas);
            /** @var Auditoria $ultimo */
            $ultimo = $ordenadas->last();
            $estado = match ($ultimo->accion) {
                'conversion_solicitada' => 'solicitada',
                'conversion_autorizada' => 'autorizada',
                'conversion_rechazada' => 'rechazada',
            };

            if ($soloPendientes && $estado !== 'solicitada') {
                continue;
            }

            $cuentas = Usuario::where('perfil_proveedor_id', $perfilId)->get();
            $primera = $cuentas->isNotEmpty() ? EmpresaUsuariosService::primeraCuenta($cuentas) : null;
            $extras = $cuentas
                ->filter(fn (Usuario $u) => $primera !== null && $u->id !== $primera->id && $u->baja_procesada_en === null)
                ->pluck('id')
                ->values()
                ->all();

            $hacia = $this->parseHacia($ultimo->detalle);
            $desde = $hacia === TipoCuenta::Empresa ? TipoCuenta::Negocio : TipoCuenta::Empresa;

            if ($cuentas->isNotEmpty()) {
                $activa = $cuentas->first(fn (Usuario $u) => $u->baja_procesada_en === null) ?? $cuentas->first();
                if ($activa->tipo_cuenta === TipoCuenta::Negocio) {
                    $desde = TipoCuenta::Negocio;
                } elseif (in_array($activa->tipo_cuenta, [TipoCuenta::Empresa, TipoCuenta::Proveedor], true)) {
                    $desde = TipoCuenta::Empresa;
                }
            }

            $salida[] = $this->out(
                perfilId: (string) $perfilId,
                desde: $desde->value,
                hacia: $hacia->value,
                estado: $estado,
                extras: $extras,
                detalle: $ultimo->detalle,
                pedidoEn: $ultimo->creado_en?->toIso8601String(),
                actorId: $ultimo->actor_usuario_id,
            );
        }

        return $salida;
    }

    public function rechazarConversion(Usuario $admin, string $perfilId): array
    {
        $pedido = $this->pedidoPendiente($perfilId);
        if ($pedido === null) {
            abort(409, 'No hay un pedido de conversión pendiente');
        }

        $this->auditoria->registrarEvento(
            $admin->id,
            'conversion_rechazada',
            'perfil_proveedor',
            $perfilId,
            $pedido->detalle,
        );

        $todas = $this->listarConversiones(false);

        return collect($todas)->firstWhere('perfil_proveedor_id', $perfilId);
    }

    public function autorizarConversion(Usuario $admin, string $perfilId, array $datos): array
    {
        $pedido = $this->pedidoPendiente($perfilId);
        if ($pedido === null) {
            abort(409, 'No hay un pedido de conversión pendiente');
        }

        $cuentas = Usuario::where('perfil_proveedor_id', $perfilId)->get();
        if ($cuentas->isEmpty()) {
            abort(404, 'No existe ese perfil');
        }

        $primera = EmpresaUsuariosService::primeraCuenta($cuentas);
        $activas = $this->contarSolicitudesActivasPerfil($perfilId, $primera->perfil_cliente_id);
        if ($activas > 0) {
            abort(409, self::MOTIVO_SOLICITUDES_ACTIVAS);
        }

        $hacia = $this->parseHacia($pedido->detalle);
        $extras = $cuentas
            ->filter(fn (Usuario $u) => $u->id !== $primera->id && $u->baja_procesada_en === null)
            ->values();

        if ($hacia === TipoCuenta::Negocio && $extras->isNotEmpty()) {
            $confirmados = array_values(array_unique(array_map('strval', $datos['extras_a_eliminar'] ?? [])));
            sort($confirmados);
            $ids = $extras->pluck('id')->map('strval')->values()->all();
            sort($ids);

            if ($confirmados !== $ids) {
                abort(409, 'Hay que confirmar el listado de extras a eliminar para pasar a negocio');
            }
        }

        DB::transaction(function () use ($admin, $perfilId, $pedido, $primera, $extras, $hacia) {
            if ($hacia === TipoCuenta::Negocio && $extras->isNotEmpty()) {
                foreach ($extras as $extra) {
                    $this->empresaUsuarios->reasignarTecnicoServicios($perfilId, $extra->id, $primera->id);
                }
                foreach ($extras as $extra) {
                    $this->empresaUsuarios->bajaUsuarioExtra($primera, $extra->id, []);
                }
            }

            if ($hacia === TipoCuenta::Negocio) {
                $primera->tipo_cuenta = TipoCuenta::Negocio->value;
                $primera->funcion = FuncionProveedor::AdministrativoCampo->value;
            } else {
                $primera->tipo_cuenta = TipoCuenta::Empresa->value;
                $primera->funcion = FuncionProveedor::Administrativo->value;
            }
            $primera->save();

            $this->auditoria->registrarEvento(
                $admin->id,
                'conversion_autorizada',
                'perfil_proveedor',
                $perfilId,
                $pedido->detalle,
            );
        });

        $todas = $this->listarConversiones(false);

        return collect($todas)->firstWhere('perfil_proveedor_id', $perfilId);
    }

    public function contarSolicitudesActivasPerfil(?string $perfilProveedorId, ?string $perfilClienteId): int
    {
        $activas = Solicitud::whereIn('estado', [
            EstadoSolicitud::Abierta->value,
            EstadoSolicitud::Asignada->value,
        ])->get()->keyBy('id');

        $ids = [];

        if ($perfilClienteId !== null) {
            foreach ($activas as $sol) {
                if ($sol->perfil_cliente_id === $perfilClienteId) {
                    $ids[$sol->id] = true;
                }
            }
        }

        if ($perfilProveedorId !== null) {
            $servicios = Servicio::where('perfil_proveedor_id', $perfilProveedorId)
                ->whereIn('estado', [
                    EstadoServicio::Pendiente->value,
                    EstadoServicio::EnCurso->value,
                    EstadoServicio::PendienteHistorial->value,
                ])->get();

            foreach ($servicios as $srv) {
                if ($activas->has($srv->solicitud_id)) {
                    $ids[$srv->solicitud_id] = true;
                }
            }

            $cotizaciones = Cotizacion::where('perfil_proveedor_id', $perfilProveedorId)
                ->whereIn('estado', [
                    EstadoCotizacion::Enviada->value,
                    EstadoCotizacion::Aceptada->value,
                ])->get();

            foreach ($cotizaciones as $cot) {
                if ($activas->has($cot->solicitud_id)) {
                    $ids[$cot->solicitud_id] = true;
                }
            }

            $participaciones = Participacion::where('perfil_proveedor_id', $perfilProveedorId)
                ->whereIn('estado', [
                    EstadoParticipacion::Aceptada->value,
                    EstadoParticipacion::Cotizada->value,
                ])->get();

            foreach ($participaciones as $par) {
                $sol = $activas->get($par->solicitud_id);
                if ($sol !== null && $sol->estado === EstadoSolicitud::Abierta) {
                    $ids[$sol->id] = true;
                }
            }
        }

        return count($ids);
    }

    private function pedidoPendiente(string $perfilId): ?Auditoria
    {
        $filas = Auditoria::where('entidad', 'perfil_proveedor')
            ->where('entidad_id', $perfilId)
            ->whereIn('accion', self::ACCIONES_CONVERSION)
            ->get();

        if ($filas->isEmpty()) {
            return null;
        }

        $ultimo = $this->ordenarEventos($filas)->last();
        if ($ultimo->accion !== 'conversion_solicitada') {
            return null;
        }

        return $ultimo;
    }

    private function ordenarEventos(Collection $filas): Collection
    {
        return $filas->sort(function (Auditoria $a, Auditoria $b) {
            $aTiene = $a->creado_en !== null ? 1 : 0;
            $bTiene = $b->creado_en !== null ? 1 : 0;
            if ($aTiene !== $bTiene) {
                return $aTiene <=> $bTiene;
            }
            $aFecha = $a->creado_en?->format('Y-m-d H:i:s.u') ?? '';
            $bFecha = $b->creado_en?->format('Y-m-d H:i:s.u') ?? '';
            if ($aFecha !== $bFecha) {
                return strcmp($aFecha, $bFecha);
            }

            return strcmp((string) $a->id, (string) $b->id);
        })->values();
    }

    private function parseHacia(?string $detalle): TipoCuenta
    {
        return str_contains($detalle ?? '', 'hacia=negocio')
            ? TipoCuenta::Negocio
            : TipoCuenta::Empresa;
    }

    private function out(
        string $perfilId,
        string $desde,
        string $hacia,
        string $estado,
        array $extras,
        ?string $detalle,
        ?string $pedidoEn,
        ?string $actorId,
    ): array {
        return [
            'perfil_proveedor_id' => $perfilId,
            'desde' => $desde,
            'hacia' => $hacia,
            'estado' => $estado,
            'extras' => $extras,
            'detalle' => $detalle,
            'pedido_en' => $pedidoEn,
            'actor_usuario_id' => $actorId,
        ];
    }
}
