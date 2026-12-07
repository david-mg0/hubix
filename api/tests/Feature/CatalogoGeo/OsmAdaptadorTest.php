<?php

namespace Tests\Feature\CatalogoGeo;

use App\Enums\TipoCuenta;
use App\Enums\TipoPerfilCliente;
use App\Models\PerfilCliente;
use App\Models\Ubicacion;
use App\Models\Usuario;
use App\Services\CatalogoGeo\OsmService;
use App\Services\Compartido\ResultadoExterno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OsmAdaptadorTest extends TestCase
{
    use RefreshDatabase;

    private const DIR = [
        'calle_numero' => 'Calle 1',
        'colonia' => 'Centro',
        'ciudad' => 'Tijuana',
        'estado' => 'Baja California',
        'codigo_postal' => '22000',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function crearUsuario(TipoCuenta $tipo): Usuario
    {
        $perfilClienteId = null;
        if ($tipo === TipoCuenta::Cliente) {
            $perfil = PerfilCliente::create(['tipo' => TipoPerfilCliente::Persona]);
            $perfilClienteId = $perfil->id;
        }

        return Usuario::create([
            'nombre' => 'Usuario Mapa',
            'correo' => 'mapa-' . uniqid() . '@example.com',
            'contrasena_hash' => Hash::make('secreto12'),
            'telefono' => '5522222222',
            'tipo_cuenta' => $tipo,
            'perfil_cliente_id' => $perfilClienteId,
        ]);
    }

    public function test_url_mapa_con_coords(): void
    {
        $url = app(OsmService::class)->urlMapa(32.5, -117.0);
        $this->assertStringContainsString('mlat=32.5', $url);
        $this->assertStringContainsString('mlon=-117', $url);
    }

    public function test_tesela_y_atribucion(): void
    {
        config([
            'nexora.osm.tile_url' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            'nexora.osm.attribution' => '© OpenStreetMap contributors',
        ]);
        $osm = app(OsmService::class);
        $this->assertStringContainsString('{z}', $osm->teselaUrl());
        $this->assertStringContainsString('OpenStreetMap', $osm->atribucionOsm());
    }

    public function test_user_agent_incluye_email(): void
    {
        config([
            'nexora.osm.user_agent' => 'Nexora/0.1',
            'nexora.osm.contact_email' => 'nexora@example.com',
        ]);
        $ua = app(OsmService::class)->userAgentNominatim();
        $this->assertStringContainsString('Nexora/0.1', $ua);
        $this->assertStringContainsString('nexora@example.com', $ua);
    }

    public function test_geocodificar_desactivado(): void
    {
        config(['nexora.osm.geocoding_enabled' => false]);
        $punto = app(OsmService::class)->geocodificarUbicacion(
            self::DIR['calle_numero'],
            self::DIR['colonia'],
            self::DIR['ciudad'],
            self::DIR['estado'],
            self::DIR['codigo_postal'],
        );

        $this->assertNull($punto['latitud']);
        $this->assertSame(ResultadoExterno::ESTADO_OMITIDO, $punto['geocodificacion']->estado);
        $this->assertStringContainsString('openstreetmap.org', $punto['mapa_url']);
    }

    public function test_geocodificar_mock_y_cache(): void
    {
        config([
            'nexora.osm.geocoding_enabled' => true,
            'nexora.osm.user_agent' => 'Nexora/0.1',
            'nexora.osm.contact_email' => 'nexora@example.com',
        ]);

        Http::fake([
            'nominatim.openstreetmap.org/search*' => Http::response([
                ['lat' => '32.5149', 'lon' => '-117.0382', 'display_name' => 'Tijuana'],
            ], 200),
        ]);

        $osm = app(OsmService::class);
        $p1 = $osm->geocodificarUbicacion(
            self::DIR['calle_numero'],
            self::DIR['colonia'],
            self::DIR['ciudad'],
            self::DIR['estado'],
            self::DIR['codigo_postal'],
        );
        $p2 = $osm->geocodificarUbicacion(
            self::DIR['calle_numero'],
            self::DIR['colonia'],
            self::DIR['ciudad'],
            self::DIR['estado'],
            self::DIR['codigo_postal'],
        );

        $this->assertEqualsWithDelta(32.5149, $p1['latitud'], 0.0001);
        $this->assertSame(ResultadoExterno::ESTADO_ENVIADO, $p1['geocodificacion']->estado);
        $this->assertSame('Tijuana', $p2['etiqueta']);

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return str_contains($request->header('User-Agent')[0] ?? '', 'Nexora')
                && ($request->data()['email'] ?? null) === 'nexora@example.com';
        });
    }

    public function test_persistir_en_ubicacion_con_lat_lon(): void
    {
        $ubicacion = new Ubicacion(self::DIR);
        $punto = [
            'latitud' => 32.5,
            'longitud' => -117.0,
            'etiqueta' => 'x',
            'mapa_url' => 'https://www.openstreetmap.org/',
            'geocodificacion' => new ResultadoExterno(ResultadoExterno::ESTADO_ENVIADO, 'ok'),
        ];

        $r = app(OsmService::class)->persistirCoordenadas($ubicacion, $punto);
        $this->assertSame(ResultadoExterno::ESTADO_ENVIADO, $r->estado);
        $this->assertSame(32.5, $ubicacion->latitud);
        $this->assertSame(-117.0, $ubicacion->longitud);
    }

    public function test_persistir_sin_atributos_omite(): void
    {
        $destino = (object) ['calle' => 'x'];
        $punto = [
            'latitud' => 32.5,
            'longitud' => -117.0,
            'etiqueta' => 'x',
            'mapa_url' => 'https://www.openstreetmap.org/',
            'geocodificacion' => new ResultadoExterno(ResultadoExterno::ESTADO_ENVIADO, 'ok'),
        ];

        $r = app(OsmService::class)->persistirCoordenadas($destino, $punto);
        $this->assertSame(ResultadoExterno::ESTADO_OMITIDO, $r->estado);
        $this->assertStringContainsString('columnas', $r->detalle);
    }

    public function test_persistir_con_columnas_hook(): void
    {
        $destino = (object) ['latitud' => null, 'longitud' => null];
        $punto = [
            'latitud' => 32.5,
            'longitud' => -117.0,
            'etiqueta' => 'x',
            'mapa_url' => 'https://www.openstreetmap.org/',
            'geocodificacion' => new ResultadoExterno(ResultadoExterno::ESTADO_ENVIADO, 'ok'),
        ];

        $r = app(OsmService::class)->persistirCoordenadas($destino, $punto);
        $this->assertSame(ResultadoExterno::ESTADO_ENVIADO, $r->estado);
        $this->assertSame(32.5, $destino->latitud);
        $this->assertSame(-117.0, $destino->longitud);
    }

    public function test_admin_mapa_omitido(): void
    {
        config(['nexora.osm.geocoding_enabled' => false]);
        Sanctum::actingAs($this->crearUsuario(TipoCuenta::Administrador));

        $resp = $this->getJson('/api/v1/admin/mapa?' . http_build_query(self::DIR));
        $resp->assertOk()
            ->assertJson([
                'estado' => 'omitido',
            ]);
        $this->assertStringContainsString('OpenStreetMap', $resp->json('atribucion'));
        $this->assertStringContainsString('{z}', $resp->json('tesela_url'));
    }

    public function test_url_nominatim_reversa_deriva_de_search(): void
    {
        config(['nexora.osm.nominatim_url' => 'https://nominatim.openstreetmap.org/search']);
        $this->assertSame(
            'https://nominatim.openstreetmap.org/reverse',
            app(OsmService::class)->urlNominatimReversa(),
        );
    }

    public function test_geocodificar_consulta_mock(): void
    {
        config([
            'nexora.osm.geocoding_enabled' => true,
            'nexora.osm.contact_email' => 'nexora@example.com',
        ]);

        Http::fake([
            'nominatim.openstreetmap.org/search*' => Http::response([
                ['lat' => '32.5149', 'lon' => '-117.0382', 'display_name' => 'Tijuana'],
            ], 200),
        ]);

        $osm = app(OsmService::class);
        $p1 = $osm->geocodificarConsulta('Blvd. Agua Caliente 123, Tijuana');
        $p2 = $osm->geocodificarConsulta('Blvd. Agua Caliente 123, Tijuana');

        $this->assertEqualsWithDelta(32.5149, $p1['latitud'], 0.0001);
        $this->assertSame(ResultadoExterno::ESTADO_ENVIADO, $p1['geocodificacion']->estado);
        $this->assertSame('Tijuana', $p2['etiqueta']);
        $this->assertStringNotContainsString('User-Agent', $p1['etiqueta'] . $p1['geocodificacion']->detalle);
        Http::assertSentCount(1);
    }

    public function test_geocodificar_reversa_mock(): void
    {
        config([
            'nexora.osm.geocoding_enabled' => true,
            'nexora.osm.contact_email' => 'nexora@example.com',
        ]);

        Http::fake([
            'nominatim.openstreetmap.org/reverse*' => Http::response([
                'lat' => '32.5149',
                'lon' => '-117.0382',
                'display_name' => 'Calle 1, Centro, Tijuana',
                'address' => [
                    'road' => 'Calle 1',
                    'house_number' => '100',
                    'suburb' => 'Zona Centro',
                    'city' => 'Tijuana',
                    'state' => 'Baja California',
                    'postcode' => '22000',
                ],
            ], 200),
        ]);

        $osm = app(OsmService::class);
        $dir1 = $osm->geocodificarReversa(32.5149, -117.0382);
        $dir2 = $osm->geocodificarReversa(32.5149, -117.0382);

        $this->assertSame('Calle 1 100', $dir1['calle']);
        $this->assertSame('Zona Centro', $dir1['colonia']);
        $this->assertSame('Tijuana', $dir1['ciudad']);
        $this->assertSame('Baja California', $dir1['estado']);
        $this->assertSame('22000', $dir1['codigo_postal']);
        $this->assertSame(ResultadoExterno::ESTADO_ENVIADO, $dir1['geocodificacion']->estado);
        $this->assertSame('Zona Centro', $dir2['colonia']);
        Http::assertSentCount(1);
    }

    public function test_geocodificar_reversa_desactivado(): void
    {
        config(['nexora.osm.geocoding_enabled' => false]);
        $dir = app(OsmService::class)->geocodificarReversa(32.5, -117.0);
        $this->assertSame('', $dir['calle']);
        $this->assertSame(ResultadoExterno::ESTADO_OMITIDO, $dir['geocodificacion']->estado);
    }

    public function test_mapa_buscar_exige_auth(): void
    {
        $this->getJson('/api/v1/mapa/buscar?q=Tijuana')
            ->assertStatus(401)
            ->assertExactJson(['detail' => 'Falta el token']);
    }

    public function test_mapa_buscar_cliente(): void
    {
        config([
            'nexora.osm.geocoding_enabled' => true,
            'nexora.osm.contact_email' => 'nexora@example.com',
        ]);

        Http::fake([
            'nominatim.openstreetmap.org/search*' => Http::response([
                ['lat' => '32.5149', 'lon' => '-117.0382', 'display_name' => 'Tijuana'],
            ], 200),
        ]);

        Sanctum::actingAs($this->crearUsuario(TipoCuenta::Cliente));

        $resp = $this->getJson('/api/v1/mapa/buscar?q=Tijuana+centro');
        $resp->assertOk();
        $this->assertEqualsWithDelta(32.5149, $resp->json('latitud'), 0.0001);
        $this->assertEqualsWithDelta(-117.0382, $resp->json('longitud'), 0.0001);
        $this->assertStringNotContainsString('nexora@example.com', strtolower(json_encode($resp->json())));
        $this->assertStringNotContainsString('user-agent', strtolower(json_encode($resp->json())));
    }

    public function test_mapa_reversa_admin(): void
    {
        config(['nexora.osm.geocoding_enabled' => true]);

        Http::fake([
            'nominatim.openstreetmap.org/reverse*' => Http::response([
                'lat' => '32.5149',
                'lon' => '-117.0382',
                'display_name' => 'Calle 1, Centro, Tijuana',
                'address' => [
                    'road' => 'Calle 1',
                    'house_number' => '100',
                    'suburb' => 'Zona Centro',
                    'city' => 'Tijuana',
                    'state' => 'Baja California',
                    'postcode' => '22000',
                ],
            ], 200),
        ]);

        Sanctum::actingAs($this->crearUsuario(TipoCuenta::Administrador));

        $resp = $this->getJson('/api/v1/mapa/reversa?lat=32.5149&lon=-117.0382');
        $resp->assertOk()
            ->assertJson([
                'calle' => 'Calle 1 100',
                'colonia' => 'Zona Centro',
                'ciudad' => 'Tijuana',
                'codigo_postal' => '22000',
                'geocodificacion' => 'enviado',
            ]);
    }
}
