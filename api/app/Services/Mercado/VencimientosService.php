<?php

namespace App\Services\Mercado;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoSolicitud;
use App\Models\Cotizacion;
use App\Models\Participacion;
use App\Services\Compartido\AvisosService;
use Carbon\CarbonInterface;

class VencimientosService
{
    public const PLAZO_COTIZAR_HORAS = 24;

    public function __construct(
        private readonly AvisosService $avisos,
    ) {}

    public function vencerAceptadas(?CarbonInterface $ahora = null): int
    {
        $instante = ($ahora ?? now())->copy()->utc();
        $vencidas = 0;

        $participaciones = Participacion::with('solicitud')
            ->where('estado', EstadoParticipacion::Aceptada->value)
            ->whereNotNull('aceptada_en')
            ->get();

        foreach ($participaciones as $participacion) {
            $solicitud = $participacion->solicitud;
            if ($solicitud === null || $solicitud->estado !== EstadoSolicitud::Abierta) {
                continue;
            }
            $limite = $participacion->aceptada_en->copy()->utc()->addHours(self::PLAZO_COTIZAR_HORAS);
            if ($instante->lt($limite)) {
                continue;
            }

            $participacion->estado = EstadoParticipacion::Vencida->value;
            $participacion->save();
            $vencidas++;

            $this->avisos->avisarVencimiento($solicitud, $participacion->perfil_proveedor_id);
        }

        return $vencidas;
    }

    public function descartarCotizacionesHuerfanas(): int
    {
        $descartadas = 0;
        $cotizaciones = Cotizacion::with('solicitud')
            ->where('estado', EstadoCotizacion::Enviada->value)
            ->get();

        foreach ($cotizaciones as $cotizacion) {
            $solicitud = $cotizacion->solicitud;
            if ($solicitud !== null && $solicitud->estado === EstadoSolicitud::Abierta) {
                continue;
            }

            $cotizacion->estado = EstadoCotizacion::Descartada->value;
            $cotizacion->save();
            $descartadas++;
        }

        return $descartadas;
    }

    public function ejecutarCiclo24h(?CarbonInterface $ahora = null): array
    {
        return [
            'vencidas' => $this->vencerAceptadas($ahora),
            'cotizaciones_descartadas' => $this->descartarCotizacionesHuerfanas(),
        ];
    }
}
