<?php

namespace App\Services\CatalogoGeo;

use App\Services\Compartido\ArchivosService;
use App\Services\Compartido\ResultadoExterno;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EvidenciasService
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const TIPOS_OK = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    public function __construct(private readonly ArchivosService $archivos) {}

    public function subirFotoCaso(UploadedFile $archivo): array
    {
        $contenido = $archivo->get();
        if ($contenido === false || $contenido === '') {
            throw ValidationException::withMessages(['archivo' => ['El archivo está vacío']]);
        }

        if (strlen($contenido) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['archivo' => ['La foto no puede pesar más de 5 MB']]);
        }

        $nombreOriginal = $archivo->getClientOriginalName() ?: 'foto.jpg';
        $ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION)) ?: 'jpg';
        if (! in_array($ext, self::TIPOS_OK, true)) {
            throw ValidationException::withMessages(['archivo' => ['Usa JPG, PNG, WEBP o GIF']]);
        }

        $resultado = $this->archivos->subirContenido($contenido, $nombreOriginal, 'nexora/casos');

        if ($resultado->estado === ResultadoExterno::ESTADO_ENVIADO && $resultado->referencia) {
            return [
                'id' => null,
                'url' => $resultado->referencia,
                'public_id' => null,
                'orden' => 0,
            ];
        }

        if ($resultado->estado === ResultadoExterno::ESTADO_OMITIDO && $resultado->referencia) {
            return [
                'id' => null,
                'url' => $resultado->referencia,
                'public_id' => basename($resultado->referencia),
                'orden' => 0,
            ];
        }

        $nombre = Str::uuid()->toString() . '.' . $ext;
        Storage::disk('uploads')->put($nombre, $contenido);

        return [
            'id' => null,
            'url' => '/uploads/' . $nombre,
            'public_id' => $nombre,
            'orden' => 0,
        ];
    }
}
