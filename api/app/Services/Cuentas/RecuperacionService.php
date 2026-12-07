<?php

namespace App\Services\Cuentas;

use App\Models\TokenRecuperacion;
use App\Models\Usuario;
use App\Services\Compartido\CorreoService;
use App\Services\Compartido\ResultadoExterno;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RecuperacionService
{
    public function __construct(
        private readonly CorreoService $correo,
    ) {}

    public function solicitarRecuperacion(string $correo): ResultadoExterno
    {
        $correoNorm = mb_strtolower(trim($correo));
        $usuario = Usuario::where('correo', $correoNorm)->first();

        if ($usuario === null || $usuario->baja_procesada_en !== null) {
            Log::info('recuperación omitida: correo desconocido o baja procesada');

            return new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, 'correo no elegible');
        }

        TokenRecuperacion::where('usuario_id', $usuario->id)
            ->where('usado', false)
            ->update(['usado' => true]);

        $tokenPlano = Str::random(43);
        $minutos = (int) config('nexora.recuperacion_token_minutos', 60);

        $fila = TokenRecuperacion::create([
            'usuario_id' => $usuario->id,
            'token_hash' => $this->hashToken($tokenPlano),
            'expira_en' => now()->addMinutes($minutos),
            'usado' => false,
        ]);

        $baseUrl = rtrim((string) config('nexora.app_public_url', 'http://localhost:5173'), '/');
        $enlace = "{$baseUrl}/recuperar#token={$tokenPlano}";
        $asunto = 'Nexora — recupera tu contraseña';
        $texto = "Hola {$usuario->nombre},\n\n"
            . "Recibimos un pedido para restablecer tu contraseña en Nexora.\n"
            . "Usa este enlace (válido {$minutos} minutos):\n\n"
            . "{$enlace}\n\n"
            . "Si no pediste este cambio, ignora este mensaje.\n";
        $html = "<p>Hola {$usuario->nombre},</p>"
            . '<p>Recibimos un pedido para restablecer tu contraseña en Nexora.</p>'
            . "<p><a href=\"{$enlace}\">Restablecer contraseña</a></p>"
            . "<p>El enlace caduca en {$minutos} minutos.</p>"
            . '<p>Si no pediste este cambio, ignora este mensaje.</p>';

        $resultado = $this->correo->enviar($usuario->correo, $asunto, $texto, $html);

        return new ResultadoExterno($resultado->estado, $resultado->detalle, $fila->id);
    }

    public function confirmarRecuperacion(string $token, string $contrasenaNueva): string
    {
        if (mb_strlen($contrasenaNueva) < 8) {
            abort(422, 'La contraseña debe tener al menos 8 caracteres');
        }

        $tokenHash = $this->hashToken(trim($token));
        $ahora = now();

        $fila = TokenRecuperacion::where('token_hash', $tokenHash)
            ->where('usado', false)
            ->first();

        if ($fila === null) {
            abort(400, 'Token inválido o ya usado');
        }

        if ($fila->expira_en !== null && $fila->expira_en->lt($ahora)) {
            abort(400, 'Token vencido');
        }

        $usuario = Usuario::find($fila->usuario_id);
        if ($usuario === null || $usuario->baja_procesada_en !== null) {
            abort(400, 'Token inválido o ya usado');
        }

        $usuario->contrasena_hash = Hash::make($contrasenaNueva);
        $usuario->save();

        TokenRecuperacion::where('usuario_id', $usuario->id)
            ->where('usado', false)
            ->update(['usado' => true]);

        return $usuario->id;
    }

    private function hashToken(string $tokenPlano): string
    {
        return hash('sha256', $tokenPlano);
    }
}
