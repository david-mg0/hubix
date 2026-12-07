<?php

namespace App\Services\Compartido;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ArchivosService
{
    public function credencialesCloudinary(): ?array
    {
        $url = trim((string) config('nexora.cloudinary.url', ''));
        if ($url !== '') {
            $parsed = parse_url($url);
            if ($parsed !== false && strtolower($parsed['scheme'] ?? '') === 'cloudinary') {
                $cloudName = urldecode(trim((string) ($parsed['host'] ?? '')));
                $apiKey = urldecode(trim((string) ($parsed['user'] ?? '')));
                $apiSecret = urldecode(trim((string) ($parsed['pass'] ?? '')));
                if ($cloudName !== '' && $apiKey !== '' && $apiSecret !== '') {
                    return [
                        'cloud_name' => $cloudName,
                        'api_key' => $apiKey,
                        'api_secret' => $apiSecret,
                    ];
                }
            }
        }

        $cloudName = trim((string) config('nexora.cloudinary.cloud_name', ''));
        $apiKey = trim((string) config('nexora.cloudinary.api_key', ''));
        $apiSecret = trim((string) config('nexora.cloudinary.api_secret', ''));
        if ($cloudName !== '' && $apiKey !== '' && $apiSecret !== '') {
            return [
                'cloud_name' => $cloudName,
                'api_key' => $apiKey,
                'api_secret' => $apiSecret,
            ];
        }

        return null;
    }

    public function cloudinaryConfigurado(): bool
    {
        return $this->credencialesCloudinary() !== null;
    }

    public function subirContenido(
        string $contenido,
        string $nombreArchivo,
        string $carpeta = 'nexora',
        string $resourceType = 'auto',
    ): ResultadoExterno {
        if ($contenido === '') {
            return new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, 'archivo vacío');
        }

        $creds = $this->credencialesCloudinary();
        if ($creds === null) {
            return $this->guardarLocal($contenido, $nombreArchivo);
        }

        $timestamp = (string) time();
        $params = ['folder' => $carpeta, 'timestamp' => $timestamp];
        ksort($params);
        $cuerpoFirma = collect($params)->map(fn ($v, $k) => "{$k}={$v}")->implode('&');
        $firma = sha1($cuerpoFirma . $creds['api_secret']);

        $url = "https://api.cloudinary.com/v1_1/{$creds['cloud_name']}/{$resourceType}/upload";

        try {
            $respuesta = Http::timeout(60)
                ->attach('file', $contenido, $nombreArchivo)
                ->post($url, [
                    'api_key' => $creds['api_key'],
                    'timestamp' => $timestamp,
                    'folder' => $carpeta,
                    'signature' => $firma,
                ]);

            if (! $respuesta->successful()) {
                return new ResultadoExterno(ResultadoExterno::ESTADO_FALLIDO, "HTTP {$respuesta->status()}");
            }

            $cuerpo = $respuesta->json();
            $publicId = (string) ($cuerpo['public_id'] ?? '');
            $urlSegura = (string) ($cuerpo['secure_url'] ?? $cuerpo['url'] ?? '');
            if ($publicId === '' || $urlSegura === '') {
                return new ResultadoExterno(ResultadoExterno::ESTADO_FALLIDO, 'respuesta Cloudinary incompleta');
            }

            return new ResultadoExterno(ResultadoExterno::ESTADO_ENVIADO, 'subido', $urlSegura);
        } catch (\Throwable $e) {
            Log::warning("Cloudinary falló | {$nombreArchivo}: {$e->getMessage()}");
            return new ResultadoExterno(ResultadoExterno::ESTADO_FALLIDO, $e->getMessage());
        }
    }

    public function subirArchivo(UploadedFile $archivo, string $carpeta = 'nexora'): ResultadoExterno
    {
        $contenido = $archivo->get();
        if ($contenido === false || $contenido === '') {
            return new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, 'archivo vacío');
        }

        return $this->subirContenido($contenido, $archivo->getClientOriginalName(), $carpeta);
    }

    private function guardarLocal(string $contenido, string $nombreArchivo): ResultadoExterno
    {
        $ext = pathinfo($nombreArchivo, PATHINFO_EXTENSION);
        $nombre = Str::uuid()->toString() . ($ext !== '' ? '.' . strtolower($ext) : '');
        Storage::disk('uploads')->put($nombre, $contenido);

        return new ResultadoExterno(
            ResultadoExterno::ESTADO_OMITIDO,
            'Guardado local en /uploads (Cloudinary no configurado)',
            '/uploads/' . $nombre,
        );
    }
}
