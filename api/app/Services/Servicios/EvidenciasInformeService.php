<?php

namespace App\Services\Servicios;

use App\Models\Evidencia;
use App\Models\HistorialServicio;
use Illuminate\Support\Collection;

class EvidenciasInformeService
{
    public const MAX_FOTOS = 3;

    public function fotosDeSolicitud(string $solicitudId): array
    {
        return Evidencia::where('solicitud_id', $solicitudId)
            ->orderBy('orden')
            ->get()
            ->map(fn (Evidencia $ev) => $this->formatear($ev))
            ->values()
            ->all();
    }

    public function fotosDeInforme(string $historialId): array
    {
        return Evidencia::where('historial_servicio_id', $historialId)
            ->orderBy('orden')
            ->get()
            ->map(fn (Evidencia $ev) => $this->formatear($ev))
            ->values()
            ->all();
    }

    public function guardarFotosInforme(HistorialServicio $informe, array $fotos): array
    {
        if (count($fotos) > self::MAX_FOTOS) {
            abort(422, 'Máximo ' . self::MAX_FOTOS . ' fotos');
        }

        $salida = [];
        foreach (array_values($fotos) as $orden => $foto) {
            $fila = Evidencia::create([
                'solicitud_id' => null,
                'historial_servicio_id' => $informe->id,
                'url' => trim((string) $foto['url']),
                'public_id' => isset($foto['public_id']) && trim((string) $foto['public_id']) !== ''
                    ? trim((string) $foto['public_id'])
                    : null,
                'orden' => $orden,
            ]);
            $salida[] = $this->formatear($fila);
        }

        return $salida;
    }

    private function formatear(Evidencia $fila): array
    {
        return [
            'id' => $fila->id,
            'url' => $fila->url,
            'public_id' => $fila->public_id,
            'orden' => (int) $fila->orden,
        ];
    }
}
