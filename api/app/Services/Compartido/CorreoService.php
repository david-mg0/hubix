<?php

namespace App\Services\Compartido;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class CorreoService
{
    public function estaConfigurado(): bool
    {
        $user = trim((string) config('nexora.smtp.user', ''));
        $pass = trim((string) config('nexora.smtp.password', ''));

        return $user !== '' && $pass !== '';
    }

    public function enviar(
        string $para,
        string $asunto,
        string $cuerpoTexto,
        ?string $cuerpoHtml = null,
    ): ResultadoExterno {
        $destinatario = trim($para);
        if ($destinatario === '') {
            return new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, 'Sin destinatario');
        }

        if (! $this->estaConfigurado()) {
            Log::info("correo omitido (sin credencial Google SMTP) → {$destinatario} | {$asunto}");
            return new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, 'Google SMTP no configurado');
        }

        $remitente = trim((string) (config('nexora.smtp.from') ?: config('nexora.smtp.user')));

        try {
            Mail::send([], [], function ($message) use ($destinatario, $remitente, $asunto, $cuerpoTexto, $cuerpoHtml) {
                $message->to($destinatario)
                    ->from($remitente, (string) config('app.name', 'Nexora'))
                    ->subject($asunto)
                    ->text($cuerpoTexto);
                if ($cuerpoHtml !== null && $cuerpoHtml !== '') {
                    $message->html($cuerpoHtml);
                }
            });
        } catch (\Throwable $e) {
            Log::warning("correo fallido → {$destinatario} | {$asunto}: {$e->getMessage()}");
            return new ResultadoExterno(ResultadoExterno::ESTADO_FALLIDO, $e->getMessage());
        }

        Log::info("correo enviado → {$destinatario} | {$asunto}");
        return new ResultadoExterno(ResultadoExterno::ESTADO_ENVIADO, 'enviado');
    }
}
