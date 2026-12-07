<?php

namespace App\Services\CatalogoGeo;

use App\Models\Ubicacion;
use App\Services\Compartido\ResultadoExterno;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OsmService
{
    public function userAgentNominatim(): string
    {
        $base = trim((string) config('nexora.osm.user_agent', 'Nexora/0.1')) ?: 'Nexora/0.1';
        $email = trim((string) config('nexora.osm.contact_email', ''));
        if ($email !== '' && ! str_contains(strtolower($base), strtolower($email))) {
            return "{$base} (contacto: {$email})";
        }

        return $base;
    }

    public function urlNominatimSearch(): string
    {
        return trim((string) config('nexora.osm.nominatim_url', 'https://nominatim.openstreetmap.org/search'))
            ?: 'https://nominatim.openstreetmap.org/search';
    }

    public function urlNominatimReversa(): string
    {
        $search = rtrim($this->urlNominatimSearch(), '/');
        if (str_ends_with($search, '/search')) {
            return substr($search, 0, -7) . '/reverse';
        }

        return 'https://nominatim.openstreetmap.org/reverse';
    }

    public function urlMapa(?float $latitud = null, ?float $longitud = null, string $etiqueta = ''): string
    {
        if ($latitud !== null && $longitud !== null) {
            return "https://www.openstreetmap.org/?mlat={$latitud}&mlon={$longitud}#map=17/{$latitud}/{$longitud}";
        }
        $limpia = trim($etiqueta);
        if ($limpia !== '') {
            return 'https://www.openstreetmap.org/search?query=' . urlencode($limpia);
        }

        return 'https://www.openstreetmap.org/';
    }

    public function teselaUrl(): string
    {
        return trim((string) config('nexora.osm.tile_url', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'))
            ?: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    }

    public function atribucionOsm(): string
    {
        return trim((string) config('nexora.osm.attribution', '© OpenStreetMap contributors'))
            ?: '© OpenStreetMap contributors';
    }

    public function persistirCoordenadas(object $ubicacion, array $punto): ResultadoExterno
    {
        if ($punto['latitud'] === null || $punto['longitud'] === null) {
            return new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, 'sin coordenadas para persistir');
        }

        $tieneCols = $ubicacion instanceof Ubicacion
            || (property_exists($ubicacion, 'latitud') && property_exists($ubicacion, 'longitud'));

        if (! $tieneCols) {
            Log::info('OSM: no se guardan lat/lon; `ubicacion` no tiene columnas (Andrés / RN-012)');

            return new ResultadoExterno(
                ResultadoExterno::ESTADO_OMITIDO,
                'ubicacion sin latitud/longitud — Andrés debe agregar columnas',
                $punto['mapa_url'],
            );
        }

        $ubicacion->latitud = $punto['latitud'];
        $ubicacion->longitud = $punto['longitud'];

        return new ResultadoExterno(ResultadoExterno::ESTADO_ENVIADO, 'coordenadas guardadas', $punto['mapa_url']);
    }

    public function geocodificarConsulta(string $consulta): array
    {
        $etiqueta = trim($consulta);
        if ($etiqueta === '') {
            return $this->puntoSinCoords('', new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, 'consulta vacía'));
        }

        $clave = 'osm:search:' . md5(mb_strtolower($etiqueta));
        $cached = Cache::get($clave);
        if ($cached !== null) {
            return $cached;
        }

        if (! config('nexora.osm.geocoding_enabled', true)) {
            $punto = $this->puntoSinCoords(
                $etiqueta,
                new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, 'geocodificación desactivada'),
            );
            Cache::put($clave, $punto, now()->addHours(6));

            return $punto;
        }

        $params = $this->paramsContacto([
            'q' => $etiqueta,
            'format' => 'json',
            'limit' => '1',
            'addressdetails' => '0',
        ]);

        try {
            $filas = $this->nominatimGet($this->urlNominatimSearch(), $params);
        } catch (\Throwable $e) {
            Log::warning("OSM Nominatim falló | {$etiqueta}: {$e->getMessage()}");

            return $this->puntoSinCoords($etiqueta, new ResultadoExterno(ResultadoExterno::ESTADO_FALLIDO, $e->getMessage()));
        }

        if (! is_array($filas) || count($filas) === 0) {
            $punto = $this->puntoSinCoords($etiqueta, new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, 'sin coincidencias'));
            Cache::put($clave, $punto, now()->addHours(6));

            return $punto;
        }

        $primero = $filas[0];
        if (! is_array($primero) || ! isset($primero['lat'], $primero['lon']) || ! is_numeric($primero['lat']) || ! is_numeric($primero['lon'])) {
            return $this->puntoSinCoords(
                $etiqueta,
                new ResultadoExterno(ResultadoExterno::ESTADO_FALLIDO, 'coords inválidas'),
            );
        }

        $lat = (float) $primero['lat'];
        $lon = (float) $primero['lon'];
        $display = (string) ($primero['display_name'] ?? $etiqueta);
        if ($display === '') {
            $display = $etiqueta;
        }

        $punto = [
            'latitud' => $lat,
            'longitud' => $lon,
            'etiqueta' => $display,
            'mapa_url' => $this->urlMapa($lat, $lon),
            'geocodificacion' => new ResultadoExterno(ResultadoExterno::ESTADO_ENVIADO, 'geocodificado'),
        ];
        Cache::put($clave, $punto, now()->addHours(6));

        return $punto;
    }

    public function geocodificarUbicacion(
        string $calleNumero,
        string $colonia,
        string $ciudad,
        string $estado,
        string $codigoPostal,
    ): array {
        $partes = array_filter(
            array_map('trim', [$calleNumero, $colonia, $ciudad, $estado, $codigoPostal, 'México']),
            fn (string $p): bool => $p !== '',
        );

        return $this->geocodificarConsulta(implode(', ', $partes));
    }

    public function geocodificarReversa(float $latitud, float $longitud): array
    {
        $clave = sprintf('osm:rev:%.5f:%.5f', $latitud, $longitud);
        $cached = Cache::get($clave);
        if ($cached !== null) {
            return $cached;
        }

        if (! config('nexora.osm.geocoding_enabled', true)) {
            $direccion = $this->direccionReversaVacia(
                $latitud,
                $longitud,
                new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, 'geocodificación desactivada'),
            );
            Cache::put($clave, $direccion, now()->addHours(6));

            return $direccion;
        }

        $params = $this->paramsContacto([
            'lat' => (string) $latitud,
            'lon' => (string) $longitud,
            'format' => 'jsonv2',
            'addressdetails' => '1',
            'accept-language' => 'es',
        ]);

        try {
            $datos = $this->nominatimGet($this->urlNominatimReversa(), $params);
        } catch (\Throwable $e) {
            Log::warning("OSM Nominatim reverse falló | {$latitud},{$longitud}: {$e->getMessage()}");

            return $this->direccionReversaVacia(
                $latitud,
                $longitud,
                new ResultadoExterno(ResultadoExterno::ESTADO_FALLIDO, $e->getMessage()),
            );
        }

        if (! is_array($datos) || isset($datos['error'])) {
            $detalle = is_array($datos) && isset($datos['error']) ? (string) $datos['error'] : 'sin coincidencias';
            $direccion = $this->direccionReversaVacia(
                $latitud,
                $longitud,
                new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, $detalle),
            );
            Cache::put($clave, $direccion, now()->addHours(6));

            return $direccion;
        }

        $address = is_array($datos['address'] ?? null) ? $datos['address'] : [];
        [$calle, $colonia, $ciudad, $estado, $codigoPostal] = $this->direccionDesdeNominatim($address);
        $etiqueta = trim((string) ($datos['display_name'] ?? ''));

        $direccion = [
            'latitud' => $latitud,
            'longitud' => $longitud,
            'calle' => $calle,
            'colonia' => $colonia,
            'ciudad' => $ciudad,
            'estado' => $estado,
            'codigo_postal' => $codigoPostal,
            'etiqueta' => $etiqueta,
            'geocodificacion' => new ResultadoExterno(ResultadoExterno::ESTADO_ENVIADO, 'geocodificado'),
        ];
        Cache::put($clave, $direccion, now()->addHours(6));

        return $direccion;
    }

    public function vistaMapa(
        string $calleNumero,
        string $colonia,
        string $ciudad,
        string $estado,
        string $codigoPostal,
    ): array {
        $punto = $this->geocodificarUbicacion($calleNumero, $colonia, $ciudad, $estado, $codigoPostal);

        return [
            'punto' => $punto,
            'tesela_url' => $this->teselaUrl(),
            'atribucion' => $this->atribucionOsm(),
        ];
    }

    public function guardarUbicacion(Ubicacion $ubicacion): array
    {
        $punto = $this->geocodificarUbicacion(
            (string) $ubicacion->calle_numero,
            (string) $ubicacion->colonia,
            (string) $ubicacion->ciudad,
            (string) $ubicacion->estado,
            (string) $ubicacion->codigo_postal,
        );

        return [$punto, $this->persistirCoordenadas($ubicacion, $punto)];
    }

    private function respetarUnPorSegundo(): void
    {
        Cache::lock('osm:nominatim:lock', 10)->block(10, function (): void {
            $ultimo = Cache::get('osm:nominatim:ultimo');
            if ($ultimo !== null) {
                $espera = 1.0 - (microtime(true) - (float) $ultimo);
                if ($espera > 0) {
                    usleep((int) ($espera * 1_000_000));
                }
            }
            Cache::put('osm:nominatim:ultimo', microtime(true), 60);
        });
    }

    private function nominatimGet(string $url, array $params): mixed
    {
        $this->respetarUnPorSegundo();

        $respuesta = Http::timeout(20)
            ->withHeaders(['User-Agent' => $this->userAgentNominatim()])
            ->get($url, $params);

        $respuesta->throw();

        return $respuesta->json();
    }

    private function paramsContacto(array $params): array
    {
        $email = trim((string) config('nexora.osm.contact_email', ''));
        if ($email !== '') {
            $params['email'] = $email;
        }

        return $params;
    }

    private function puntoSinCoords(string $etiqueta, ResultadoExterno $geocodificacion): array
    {
        return [
            'latitud' => null,
            'longitud' => null,
            'etiqueta' => $etiqueta,
            'mapa_url' => $this->urlMapa(null, null, $etiqueta),
            'geocodificacion' => $geocodificacion,
        ];
    }

    private function direccionReversaVacia(
        float $latitud,
        float $longitud,
        ResultadoExterno $geocodificacion,
        string $etiqueta = '',
    ): array {
        return [
            'latitud' => $latitud,
            'longitud' => $longitud,
            'calle' => '',
            'colonia' => '',
            'ciudad' => '',
            'estado' => '',
            'codigo_postal' => '',
            'etiqueta' => $etiqueta,
            'geocodificacion' => $geocodificacion,
        ];
    }

    private function direccionDesdeNominatim(array $address): array
    {
        $road = trim((string) ($address['road'] ?? ''));
        $houseNumber = trim((string) ($address['house_number'] ?? ''));
        $calle = implode(' ', array_filter([$road, $houseNumber], fn (string $v): bool => $v !== ''));

        $colonia = trim((string) ($address['suburb'] ?? ''))
            ?: trim((string) ($address['neighbourhood'] ?? ''))
            ?: trim((string) ($address['city_district'] ?? ''));

        $ciudad = trim((string) ($address['city'] ?? ''))
            ?: trim((string) ($address['town'] ?? ''))
            ?: trim((string) ($address['village'] ?? ''))
            ?: trim((string) ($address['municipality'] ?? ''));

        $estado = trim((string) ($address['state'] ?? ''));
        $codigoPostal = trim((string) ($address['postcode'] ?? ''));

        return [$calle, $colonia, $ciudad, $estado, $codigoPostal];
    }
}
