<?php

namespace App\Services\CatalogoGeo;

use App\Models\Reporte;
use App\Models\Usuario;
use Illuminate\Support\Collection;

class ReportesService
{
    public function registrarReporte(
        string $accion,
        string $metrica,
        string $valor,
        ?string $perfilClienteId = null,
        ?string $perfilProveedorId = null,
        ?\DateTimeInterface $fecha = null,
    ): Reporte {
        return Reporte::create([
            'perfil_cliente_id' => $perfilClienteId,
            'perfil_proveedor_id' => $perfilProveedorId,
            'accion' => $accion,
            'metrica' => $metrica,
            'valor' => $valor,
            'fecha' => $fecha ?? now(),
        ]);
    }

    public function listarReportes(
        ?string $perfilClienteId = null,
        ?string $perfilProveedorId = null,
        int $limite = 200,
    ): Collection {
        $query = Reporte::query();

        if ($perfilClienteId !== null) {
            $query->where('perfil_cliente_id', $perfilClienteId);
        }
        if ($perfilProveedorId !== null) {
            $query->where('perfil_proveedor_id', $perfilProveedorId);
        }

        return $query
            ->orderByDesc('fecha')
            ->limit(max(1, min($limite, 500)))
            ->get();
    }

    public function listarReportesPerfil(Usuario $usuario): Collection
    {
        if ($usuario->perfil_cliente_id !== null) {
            return $this->listarReportes(perfilClienteId: $usuario->perfil_cliente_id);
        }

        abort(403, 'Solo un perfil cliente consulta sus reportes');
    }
}
