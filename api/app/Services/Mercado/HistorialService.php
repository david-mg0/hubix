<?php

namespace App\Services\Mercado;

use App\Enums\EstadoServicio;
use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Models\EquipoComputo;
use App\Models\HistorialServicio;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Services\Compartido\AuditoriaService;
use App\Services\Compartido\PerfilesHelper;

class HistorialService
{
    public const ESTADOS_ACTIVOS = [
        EstadoServicio::Pendiente,
        EstadoServicio::EnCurso,
        EstadoServicio::PendienteHistorial,
    ];

    public function __construct(
        private readonly AuditoriaService $auditoria,
    ) {}

    public function historialPropio(Usuario $usuario): array
    {
        $servicios = Servicio::with([
            'solicitud.categoria',
            'solicitud.equipos',
            'solicitud.perfilCliente.usuario',
            'cotizacion',
            'perfilProveedor',
            'tecnico',
            'historial.evidencias',
        ])->get();

        $ocultarCosto = PerfilesHelper::esLadoCampo($usuario);
        $salida = [];

        foreach ($servicios as $servicio) {
            $solicitud = $servicio->solicitud;
            if ($solicitud === null) {
                continue;
            }

            if ($usuario->tipo_cuenta === TipoCuenta::Cliente) {
                if ($solicitud->perfil_cliente_id !== $usuario->perfil_cliente_id) {
                    continue;
                }
            } elseif (PerfilesHelper::esProveedor($usuario)) {
                if ($servicio->perfil_proveedor_id !== $usuario->perfil_proveedor_id) {
                    continue;
                }
                if ($usuario->funcion === FuncionProveedor::Tecnico && $servicio->tecnico_usuario_id !== $usuario->id) {
                    continue;
                }
            } else {
                continue;
            }

            $item = $this->formatearItem($servicio, $solicitud);
            if ($ocultarCosto) {
                $item['costo_mxn'] = null;
            }
            $salida[] = $item;
        }

        usort($salida, function (array $a, array $b) {
            $ka = [$a['creado_en'] !== null ? 1 : 0, $a['creado_en'] ?? ''];
            $kb = [$b['creado_en'] !== null ? 1 : 0, $b['creado_en'] ?? ''];

            return $kb <=> $ka;
        });

        return $salida;
    }

    public function historialClienteAcotado(Usuario $usuario, string $perfilClienteId): array
    {
        if (! PerfilesHelper::esProveedor($usuario)) {
            abort(403, 'Solo el proveedor con servicio activo consulta este historial');
        }

        $servicios = Servicio::with([
            'solicitud.categoria',
            'solicitud.equipos',
            'solicitud.perfilCliente.usuario',
            'cotizacion',
            'perfilProveedor',
            'tecnico',
            'historial.evidencias',
        ])->get();

        $hayActivo = false;
        foreach ($servicios as $servicio) {
            $solicitud = $servicio->solicitud;
            if ($solicitud === null || $solicitud->perfil_cliente_id !== $perfilClienteId) {
                continue;
            }
            if ($servicio->perfil_proveedor_id !== $usuario->perfil_proveedor_id) {
                continue;
            }
            if (! in_array($servicio->estado, self::ESTADOS_ACTIVOS, true)) {
                continue;
            }
            if (PerfilesHelper::esLadoAdministrativo($usuario) || $servicio->tecnico_usuario_id === $usuario->id) {
                $hayActivo = true;
                break;
            }
        }

        if (! $hayActivo) {
            abort(403, 'Sin servicio activo no hay acceso al historial de ese cliente');
        }

        $salida = [];
        foreach ($servicios as $servicio) {
            $solicitud = $servicio->solicitud;
            if ($solicitud === null || $solicitud->perfil_cliente_id !== $perfilClienteId) {
                continue;
            }
            if ($servicio->estado !== EstadoServicio::Cerrado) {
                continue;
            }
            $salida[] = $this->formatearItem($servicio, $solicitud);
        }

        $this->auditoria->registrarEvento(
            actorUsuarioId: $usuario->id,
            accion: 'consulta_historial',
            entidad: 'perfil_cliente',
            entidadId: $perfilClienteId,
            detalle: "proveedor {$usuario->perfil_proveedor_id}",
        );

        usort($salida, function (array $a, array $b) {
            $ka = [$a['creado_en'] !== null ? 1 : 0, $a['creado_en'] ?? ''];
            $kb = [$b['creado_en'] !== null ? 1 : 0, $b['creado_en'] ?? ''];

            return $kb <=> $ka;
        });

        return $salida;
    }

    private function formatearItem(Servicio $servicio, Solicitud $solicitud): array
    {
        /** @var PerfilCliente|null $clientePerfil */
        $clientePerfil = $solicitud->perfilCliente;
        $clienteUsuario = $clientePerfil?->usuario;
        $nombreCliente = 'Cliente';
        if ($clientePerfil && $clientePerfil->nombre_comercial) {
            $nombreCliente = $clientePerfil->nombre_comercial;
        } elseif ($clienteUsuario) {
            $nombreCliente = $clienteUsuario->nombre;
        }

        /** @var PerfilProveedor|null $proveedorPerfil */
        $proveedorPerfil = $servicio->perfilProveedor;
        $nombreProveedor = $proveedorPerfil ? $proveedorPerfil->nombre_comercial : 'Proveedor';

        /** @var HistorialServicio|null $informe */
        $informe = $servicio->historial;
        $informeOut = null;
        if ($informe !== null) {
            $informeOut = [
                'id' => $informe->id,
                'servicio_id' => $informe->servicio_id,
                'tecnico_usuario_id' => $informe->tecnico_usuario_id,
                'descripcion' => $informe->descripcion,
                'tipo' => $informe->tipo?->value ?? $informe->tipo,
                'detalle_pieza' => $informe->detalle_pieza,
                'fecha' => $informe->fecha?->toJSON(),
                'fotos' => $informe->evidencias->map(fn ($ev) => [
                    'id' => $ev->id,
                    'url' => $ev->url,
                    'public_id' => $ev->public_id,
                    'orden' => $ev->orden,
                ])->values()->all(),
                'equipos' => [],
            ];
        }

        $equipos = $solicitud->equipos
            ->sortBy(fn (EquipoComputo $e) => mb_strtolower($e->nombre))
            ->map(fn (EquipoComputo $e) => [
                'id' => $e->id,
                'perfil_cliente_id' => $e->perfil_cliente_id,
                'nombre' => $e->nombre,
                'tipo' => $e->tipo?->value ?? ($e->tipo ?? 'otro'),
                'marca' => $e->marca,
                'modelo' => $e->modelo,
                'estado' => $e->estado?->value ?? $e->estado,
            ])
            ->values()
            ->all();

        return [
            'servicio_id' => $servicio->id,
            'solicitud_id' => $solicitud->id,
            'titulo' => $solicitud->titulo,
            'estado' => $servicio->estado->publico(),
            'perfil_proveedor_id' => $servicio->perfil_proveedor_id,
            'costo_mxn' => $servicio->cotizacion?->costo_mxn !== null ? (string) $servicio->cotizacion->costo_mxn : null,
            'creado_en' => $servicio->creado_en?->toJSON(),
            'informe' => $informeOut,
            'cliente' => $nombreCliente,
            'proveedor' => $nombreProveedor,
            'tecnico' => $servicio->tecnico?->nombre,
            'categoria' => $solicitud->categoria?->nombre,
            'equipos' => $equipos,
        ];
    }
}
