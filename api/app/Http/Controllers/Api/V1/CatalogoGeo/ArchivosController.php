<?php

namespace App\Http\Controllers\Api\V1\CatalogoGeo;

use App\Http\Controllers\Controller;
use App\Http\Requests\CatalogoGeo\SubirArchivoRequest;
use App\Http\Resources\CatalogoGeo\FotoOutResource;
use App\Services\CatalogoGeo\EvidenciasService;
use App\Services\Compartido\ClasificacionHelper;
use Illuminate\Http\JsonResponse;

class ArchivosController extends Controller
{
    public function __construct(private readonly EvidenciasService $evidencias) {}

    public function sintomas(): JsonResponse
    {
        return response()->json(ClasificacionHelper::guiaPublicacion());
    }

    public function subirFoto(SubirArchivoRequest $request): JsonResponse
    {
        $foto = $this->evidencias->subirFotoCaso($request->file('archivo'));

        return (new FotoOutResource($foto))->response()->setStatusCode(201);
    }
}
