<?php

namespace App\Http\Middleware;

use App\Enums\TipoCuenta;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SoloAdministrador
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        if ($usuario === null || $usuario->tipo_cuenta !== TipoCuenta::Administrador) {
            abort(403, 'Solo el administrador de plataforma puede registrar clientes y proveedores');
        }

        return $next($request);
    }
}
