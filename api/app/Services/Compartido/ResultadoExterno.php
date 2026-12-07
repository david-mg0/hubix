<?php

namespace App\Services\Compartido;

class ResultadoExterno
{
    public const ESTADO_ENVIADO = 'enviado';
    public const ESTADO_OMITIDO = 'omitido';
    public const ESTADO_FALLIDO = 'fallido';

    public function __construct(
        public readonly string $estado,
        public readonly string $detalle,
        public readonly ?string $referencia = null,
    ) {}

    public function toArray(): array
    {
        return [
            'estado' => $this->estado,
            'detalle' => $this->detalle,
            'referencia' => $this->referencia,
        ];
    }
}
