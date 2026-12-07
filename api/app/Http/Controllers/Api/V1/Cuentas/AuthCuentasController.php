<?php

namespace App\Http\Controllers\Api\V1\Cuentas;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cuentas\ConfirmarRecuperacionRequest;
use App\Http\Requests\Cuentas\RecuperarContrasenaRequest;
use App\Services\Cuentas\RecuperacionService;
use App\Services\Cuentas\RegistroService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthCuentasController extends Controller
{
    public function __construct(
        private readonly RecuperacionService $recuperacion,
        private readonly RegistroService $registro,
    ) {}

    public function recuperar(RecuperarContrasenaRequest $request): Response
    {
        $datos = $request->validated();
        $this->recuperacion->solicitarRecuperacion($datos['correo']);

        return response()->noContent();
    }

    public function recuperarConfirmar(ConfirmarRecuperacionRequest $request): Response
    {
        $datos = $request->validated();
        $this->recuperacion->confirmarRecuperacion($datos['token'], $datos['contrasena']);

        return response()->noContent();
    }

    public function baja(Request $request): Response
    {
        $this->registro->marcarBaja($request->user());

        return response()->noContent();
    }
}
