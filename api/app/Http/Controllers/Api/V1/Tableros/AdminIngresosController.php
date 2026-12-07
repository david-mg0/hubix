<?php

namespace App\Http\Controllers\Api\V1\Tableros;

use App\Http\Controllers\Controller;
use App\Services\Tableros\IngresosService;
use Illuminate\Http\JsonResponse;

class AdminIngresosController extends Controller
{
    public function __construct(
        private readonly IngresosService $ingresos,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json($this->ingresos->consultarIngresos());
    }
}
