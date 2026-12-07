<?php

namespace App\Console\Commands;

use App\Services\Mercado\VencimientosService;
use Illuminate\Console\Command;

class VencerCicloCommand extends Command
{
    protected $signature = 'nexora:vencer';

    protected $description = 'Ciclo 24 h: vence participaciones aceptadas sin cotizar y descarta cotizaciones huérfanas';

    public function handle(VencimientosService $vencimientos): int
    {
        $resultado = $vencimientos->ejecutarCiclo24h();
        $this->line(json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
