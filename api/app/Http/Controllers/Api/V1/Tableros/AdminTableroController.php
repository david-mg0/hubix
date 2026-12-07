<?php

namespace App\Http\Controllers\Api\V1\Tableros;

use App\Http\Controllers\Controller;
use App\Services\Tableros\TableroAdminService;
use Illuminate\Http\JsonResponse;

class AdminTableroController extends Controller
{
    public function __construct(
        private readonly TableroAdminService $tableroAdmin,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json($this->tableroAdmin->obtenerTableroAdmin());
    }
}
