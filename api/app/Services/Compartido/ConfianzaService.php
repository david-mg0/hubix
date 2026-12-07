<?php

namespace App\Services\Compartido;

use App\Enums\EstadoServicio;
use App\Enums\IntencionSolicitud;
use App\Enums\LadoCalificacion;
use App\Models\Calificacion;
use App\Models\CategoriaServicio;
use App\Models\PerfilProveedor;
use App\Models\PerfilProveedorCategoria;
use App\Models\PerfilProveedorIntencion;
use App\Models\PerfilProveedorRazon;
use App\Models\Servicio;
use App\Models\Solicitud;

class ConfianzaService
{
    public function idsCategoriasDelProveedor(string $perfilProveedorId): array
    {
        return PerfilProveedorCategoria::where('perfil_proveedor_id', $perfilProveedorId)
            ->pluck('categoria_id')
            ->all();
    }

    public function categoriasDelProveedor(string $perfilProveedorId): array
    {
        $ids = $this->idsCategoriasDelProveedor($perfilProveedorId);
        if ($ids === []) {
            return [];
        }

        return CategoriaServicio::whereIn('id', $ids)
            ->orderBy('nombre')
            ->pluck('nombre')
            ->all();
    }

    public function intencionesDelProveedor(string $perfilProveedorId): array
    {
        return PerfilProveedorIntencion::where('perfil_proveedor_id', $perfilProveedorId)
            ->pluck('intencion')
            ->all();
    }

    public function paresRazonDelProveedor(string $perfilProveedorId): array
    {
        return PerfilProveedorRazon::where('perfil_proveedor_id', $perfilProveedorId)
            ->get()
            ->map(fn ($r) => [$r->intencion, $r->razon])
            ->all();
    }

    public function proveedorCubreSolicitud(string $perfilProveedorId, Solicitud $solicitud): bool
    {
        $intenciones = $this->intencionesDelProveedor($perfilProveedorId);
        $pares = $this->paresRazonDelProveedor($perfilProveedorId);

        if ($intenciones !== [] || $pares !== []) {
            $solInt = $solicitud->intencion ?: IntencionSolicitud::Arreglar->value;
            $solCodigo = trim((string) ($solicitud->sintoma ?? ''));
            $pendiente = ClasificacionHelper::esClasificacionPendiente(
                $solCodigo !== '' ? $solCodigo : null,
                (bool) $solicitud->clasificacion_pendiente,
                $solInt,
            );
            if ($pendiente) {
                return in_array($solInt, $intenciones, true);
            }
            if ($solCodigo === '') {
                return false;
            }
            foreach ($pares as [$i, $r]) {
                if ($i === $solInt && $r === $solCodigo) {
                    return true;
                }
            }

            return false;
        }

        return PerfilProveedorCategoria::where('perfil_proveedor_id', $perfilProveedorId)
            ->where('categoria_id', $solicitud->categoria_id)
            ->exists();
    }

    public function proveedoresDeCategoria(Solicitud $solicitud): array
    {
        $activos = PerfilProveedor::where('bloqueado', false)->get();
        $resultado = [];
        foreach ($activos as $perfil) {
            if ($this->proveedorCubreSolicitud($perfil->id, $solicitud)) {
                $resultado[] = $perfil->id;
            }
        }

        return $resultado;
    }

    public function hayCobertura(Solicitud $solicitud): bool
    {
        return $this->proveedoresDeCategoria($solicitud) !== [];
    }

    public function fichaOferente(string $perfilProveedorId, string $perfilClienteId, Solicitud $solicitud): array
    {
        $categorias = $this->categoriasDelProveedor($perfilProveedorId);
        $intenciones = $this->intencionesDelProveedor($perfilProveedorId);
        sort($intenciones);
        $pares = $this->paresRazonDelProveedor($perfilProveedorId);
        usort($pares, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $coberturaEtiquetas = array_map(function ($par) {
            [$i, $c] = $par;
            $etI = ClasificacionHelper::etiquetaIntencion($i) ?? $i;
            $etR = ClasificacionHelper::etiquetaRazon($i, $c) ?? $c;

            return "{$etI}: {$etR}";
        }, $pares);

        $propios = Servicio::where('perfil_proveedor_id', $perfilProveedorId)->with('solicitud')->get();
        $idsPropios = $propios->pluck('id')->all();
        $cerradosConCliente = $propios->filter(function (Servicio $s) use ($perfilClienteId) {
            return $s->estado === EstadoServicio::Cerrado
                && $s->solicitud !== null
                && $s->solicitud->perfil_cliente_id === $perfilClienteId;
        })->count();

        $manuales = Calificacion::whereIn('servicio_id', $idsPropios)
            ->where('lado', LadoCalificacion::Cliente->value)
            ->where('es_automatica', false)
            ->get();

        $n = $manuales->count();
        $promedio = $n > 0 ? round($manuales->sum(fn ($c) => (float) $c->valor) / $n, 2) : null;

        $perfil = PerfilProveedor::find($perfilProveedorId);

        return [
            'proveedor' => $perfil && trim($perfil->nombre_comercial) !== '' ? trim($perfil->nombre_comercial) : 'Proveedor',
            'categorias' => $categorias,
            'intenciones' => $intenciones,
            'cobertura_etiquetas' => $coberturaEtiquetas,
            'promedio_manual' => $promedio,
            'n_calificaciones_manuales' => $n,
            'servicios_cerrados_con_cliente' => $cerradosConCliente,
            'dirigida' => $solicitud->dirigida_a_perfil_proveedor_id === $perfilProveedorId,
        ];
    }
}
