<?php

namespace App\Http\Middleware;

use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PerfilNoBloqueado
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        if ($usuario !== null) {
            if ($usuario->perfil_cliente_id !== null) {
                $perfil = PerfilCliente::find($usuario->perfil_cliente_id);
                if ($perfil !== null && $perfil->bloqueado) {
                    abort(403, 'El perfil está bloqueado. Contacta a Nexora');
                }
            }
            if ($usuario->perfil_proveedor_id !== null) {
                $perfil = PerfilProveedor::find($usuario->perfil_proveedor_id);
                if ($perfil !== null && $perfil->bloqueado) {
                    abort(403, 'El perfil está bloqueado. Contacta a Nexora');
                }
            }
        }

        return $next($request);
    }
}
