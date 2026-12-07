<?php

namespace Tests\Feature\Compartido;

use App\Services\Compartido\ArchivosService;
use App\Services\Compartido\AvisosService;
use App\Services\Compartido\CorreoService;
use App\Services\Compartido\ResultadoExterno;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdaptadoresTest extends TestCase
{
    public function test_correo_sin_credenciales_se_omite(): void
    {
        config(['nexora.smtp.user' => '', 'nexora.smtp.password' => '']);

        $res = app(CorreoService::class)->enviar('alguien@example.com', 'Asunto', 'Texto');
        $this->assertSame(ResultadoExterno::ESTADO_OMITIDO, $res->estado);
    }

    public function test_avisos_sin_smtp_se_omiten_sin_excepcion(): void
    {
        config(['nexora.smtp.user' => '', 'nexora.smtp.password' => '']);

        $res = app(AvisosService::class)->avisoMarca(
            ['cliente@example.com'],
            'Cliente Demo',
            'servicio_sin_iniciar',
            'No inició a tiempo',
            false,
        );

        $this->assertSame(ResultadoExterno::ESTADO_OMITIDO, $res->estado);
    }

    public function test_archivos_sin_cloudinary_guarda_local_en_uploads(): void
    {
        Storage::fake('uploads');
        config([
            'nexora.cloudinary.url' => '',
            'nexora.cloudinary.cloud_name' => '',
            'nexora.cloudinary.api_key' => '',
            'nexora.cloudinary.api_secret' => '',
        ]);

        $res = app(ArchivosService::class)->subirContenido('contenido-imagen', 'foto.png');

        $this->assertSame(ResultadoExterno::ESTADO_OMITIDO, $res->estado);
        $this->assertStringStartsWith('/uploads/', (string) $res->referencia);
    }

    public function test_archivos_con_cloudinary_sube_via_http(): void
    {
        config(['nexora.cloudinary.url' => 'cloudinary://key123:secret456@demo_cloud']);

        Http::fake([
            'https://api.cloudinary.com/v1_1/demo_cloud/auto/upload' => Http::response([
                'public_id' => 'nexora/abc123',
                'secure_url' => 'https://res.cloudinary.com/demo_cloud/image/upload/nexora/abc123.png',
            ], 200),
        ]);

        $res = app(ArchivosService::class)->subirContenido('bytes', 'evidencia.png');

        $this->assertSame(ResultadoExterno::ESTADO_ENVIADO, $res->estado);
        $this->assertSame('https://res.cloudinary.com/demo_cloud/image/upload/nexora/abc123.png', $res->referencia);
    }
}
