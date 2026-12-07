<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\Auth\UsuarioOutResource;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'correo' => ['required', 'email'],
            'contrasena' => ['required', 'string'],
        ]);

        $correo = mb_strtolower(trim($datos['correo']));
        $usuario = Usuario::where('correo', $correo)->first();

        if ($usuario === null || $usuario->baja_procesada_en !== null) {
            abort(401, 'Correo o contraseña incorrectos');
        }

        if (! Hash::check($datos['contrasena'], $usuario->contrasena_hash)) {
            abort(401, 'Correo o contraseña incorrectos');
        }

        if ($this->perfilBloqueado($usuario)) {
            abort(403, 'El perfil está bloqueado. Contacta a Nexora');
        }

        $token = $usuario->createToken('api')->plainTextToken;

        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
        ]);
    }

    public function yo(Request $request): UsuarioOutResource
    {
        return new UsuarioOutResource($request->user());
    }

    private function perfilBloqueado(Usuario $usuario): bool
    {
        if ($usuario->perfil_cliente_id !== null) {
            $perfil = PerfilCliente::find($usuario->perfil_cliente_id);
            if ($perfil !== null && $perfil->bloqueado) {
                return true;
            }
        }
        if ($usuario->perfil_proveedor_id !== null) {
            $perfil = PerfilProveedor::find($usuario->perfil_proveedor_id);
            if ($perfil !== null && $perfil->bloqueado) {
                return true;
            }
        }

        return false;
    }
}
