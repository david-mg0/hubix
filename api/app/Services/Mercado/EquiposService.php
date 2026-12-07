<?php

namespace App\Services\Mercado;

use App\Enums\EstadoEquipoComputo;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\TipoEquipoComputo;
use App\Models\EquipoComputo;
use App\Models\HistorialServicio;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\SolicitudEquipo;
use App\Models\Usuario;
use App\Services\Compartido\PerfilesHelper;
use Illuminate\Support\Collection;

class EquiposService
{
    public function listarEquipos(Usuario $usuario, bool $soloActivos = false): Collection
    {
        $perfilId = PerfilesHelper::exigirCliente($usuario);

        $query = EquipoComputo::where('perfil_cliente_id', $perfilId);
        if ($soloActivos) {
            $query->where('estado', EstadoEquipoComputo::Activo->value);
        }

        return $query->get()
            ->sortBy(fn (EquipoComputo $e) => mb_strtolower($e->nombre))
            ->values();
    }

    public function crearEquipo(Usuario $usuario, array $datos): EquipoComputo
    {
        $perfilId = PerfilesHelper::exigirCliente($usuario);
        $nombreLimpio = trim((string) $datos['nombre']);

        $duplicado = EquipoComputo::where('perfil_cliente_id', $perfilId)
            ->get()
            ->first(fn (EquipoComputo $e) => mb_strtolower($e->nombre) === mb_strtolower($nombreLimpio));

        if ($duplicado !== null) {
            abort(409, 'Ese equipo ya está registrado');
        }

        return EquipoComputo::create([
            'perfil_cliente_id' => $perfilId,
            'nombre' => $nombreLimpio,
            'tipo' => $datos['tipo'] ?? TipoEquipoComputo::Otro->value,
            'marca' => $this->limpiarOpcional($datos['marca'] ?? null),
            'modelo' => $this->limpiarOpcional($datos['modelo'] ?? null),
            'estado' => EstadoEquipoComputo::Activo->value,
        ]);
    }

    public function borrarEquipo(Usuario $usuario, string $equipoId): void
    {
        $perfilId = PerfilesHelper::exigirCliente($usuario);
        $equipo = EquipoComputo::find($equipoId);

        if ($equipo === null || $equipo->perfil_cliente_id !== $perfilId) {
            abort(404, 'No existe ese equipo');
        }
        if ($equipo->estado === EstadoEquipoComputo::EnMantenimiento) {
            abort(409, 'No se puede dar de baja un equipo en mantenimiento');
        }
        if ($equipo->estado === EstadoEquipoComputo::Inactivo) {
            abort(409, 'Ese equipo ya está inactivo');
        }

        $equipo->estado = EstadoEquipoComputo::Inactivo->value;
        $equipo->save();
    }

    public function detalleEquipo(Usuario $usuario, string $equipoId): array
    {
        $perfilId = PerfilesHelper::exigirCliente($usuario);
        $equipo = EquipoComputo::find($equipoId);

        if ($equipo === null || $equipo->perfil_cliente_id !== $perfilId) {
            abort(404, 'No existe ese equipo');
        }

        $solicitudIds = SolicitudEquipo::where('equipo_id', $equipo->id)
            ->pluck('solicitud_id')
            ->all();

        $historial = [];
        if ($solicitudIds !== []) {
            $servicios = Servicio::with(['solicitud', 'historial'])
                ->whereIn('solicitud_id', $solicitudIds)
                ->where('estado', EstadoServicio::Cerrado->value)
                ->get();

            foreach ($servicios as $servicio) {
                $solicitud = $servicio->solicitud;
                if ($solicitud === null) {
                    continue;
                }
                /** @var HistorialServicio|null $informe */
                $informe = $servicio->historial;
                $fecha = $informe?->fecha ?? $servicio->creado_en;

                $historial[] = [
                    'servicio_id' => $servicio->id,
                    'solicitud_id' => $solicitud->id,
                    'titulo' => $solicitud->titulo,
                    'tipo_informe' => $informe?->tipo?->value ?? $informe?->tipo,
                    'fecha' => $fecha?->toJSON(),
                    'estado' => $servicio->estado->publico(),
                ];
            }

            usort($historial, function (array $a, array $b) {
                $fa = $a['fecha'] !== null ? [1, $a['fecha']] : [0, ''];
                $fb = $b['fecha'] !== null ? [1, $b['fecha']] : [0, ''];

                return $fb <=> $fa;
            });
        }

        return [
            'equipo' => $equipo,
            'historial' => $historial,
        ];
    }

    public function vincularASolicitud(string $perfilClienteId, string $solicitudId, array $equipoIds): Collection
    {
        $ids = array_values(array_unique(array_map('strval', $equipoIds)));
        if ($ids === []) {
            return collect();
        }

        $propios = EquipoComputo::where('perfil_cliente_id', $perfilClienteId)
            ->get()
            ->keyBy('id');

        $elegidos = [];
        foreach ($ids as $equipoId) {
            /** @var EquipoComputo|null $equipo */
            $equipo = $propios->get($equipoId);
            if ($equipo === null) {
                abort(404, 'No existe ese equipo');
            }
            if ($equipo->estado !== EstadoEquipoComputo::Activo) {
                abort(409, 'Solo se vinculan equipos activos');
            }
            $elegidos[] = $equipo;
        }

        $ocupados = $this->equiposEnSolicitudAbierta();
        foreach ($elegidos as $equipo) {
            if (in_array($equipo->id, $ocupados, true)) {
                abort(409, 'El equipo ya está en una solicitud abierta');
            }
            $equipo->estado = EstadoEquipoComputo::EnMantenimiento->value;
            $equipo->save();

            SolicitudEquipo::create([
                'solicitud_id' => $solicitudId,
                'equipo_id' => $equipo->id,
            ]);
        }

        return collect($elegidos);
    }

    public function liberarDeSolicitud(string $solicitudId): void
    {
        $equipoIds = SolicitudEquipo::where('solicitud_id', $solicitudId)
            ->pluck('equipo_id')
            ->all();

        if ($equipoIds === []) {
            return;
        }

        EquipoComputo::whereIn('id', $equipoIds)
            ->where('estado', EstadoEquipoComputo::EnMantenimiento->value)
            ->update(['estado' => EstadoEquipoComputo::Activo->value]);
    }

    private function equiposEnSolicitudAbierta(): array
    {
        $abiertas = Solicitud::where('estado', EstadoSolicitud::Abierta->value)
            ->pluck('id')
            ->all();

        if ($abiertas === []) {
            return [];
        }

        return SolicitudEquipo::whereIn('solicitud_id', $abiertas)
            ->pluck('equipo_id')
            ->all();
    }

    private function limpiarOpcional(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $limpio = trim($valor);

        return $limpio !== '' ? $limpio : null;
    }
}
