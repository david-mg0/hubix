<?php

namespace Tests\Feature\Mercado;

use App\Enums\EstadoEquipoComputo;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\LadoCalificacion;
use App\Enums\TipoEquipoComputo;
use App\Enums\TipoHistorial;
use App\Models\Calificacion;
use App\Models\EquipoComputo;
use App\Models\HistorialServicio;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Services\Compartido\AvisosService;
use App\Services\Compartido\ClasificacionHelper;
use App\Services\Compartido\ConfianzaService;
use App\Services\Compartido\ResultadoExterno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class IntermediacionP0P1Test extends TestCase
{
    use RefreshDatabase;
    use MercadoFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->desactivarGeocoding();
    }

    public function test_sintoma_no_seguro_publica_en_paraguas(): void
    {
        $cliente = $this->crearCliente();
        $this->crearCategoria(ClasificacionHelper::CATEGORIA_PARAGUAS);
        $this->crearCategoria('Hardware');

        $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'No sé qué pasa',
            'descripcion' => 'El aparato raro',
            'intencion' => 'arreglar',
            'sintoma' => 'no_seguro',
            'clasificacion_pendiente' => true,
            'ubicacion' => $this->ubicacionDemo(),
        ])
            ->assertStatus(201)
            ->assertJsonPath('categoria', ClasificacionHelper::CATEGORIA_PARAGUAS)
            ->assertJsonPath('clasificacion_pendiente', true)
            ->assertJsonPath('sintoma', 'no_seguro')
            ->assertJsonPath('intencion', 'arreglar');
    }

    public function test_sintoma_sin_internet_sugiere_redes(): void
    {
        $cliente = $this->crearCliente();
        $this->crearCategoria('Redes');

        $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Sin wifi',
            'descripcion' => 'No hay internet',
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
        ])
            ->assertStatus(201)
            ->assertJsonPath('categoria', 'Redes')
            ->assertJsonPath('clasificacion_pendiente', false)
            ->assertJsonPath('intencion', 'arreglar')
            ->assertJsonPath('sintoma', 'sin_internet');
    }

    public function test_publicar_diagnosticar_e_instalar_y_asesoria_otro(): void
    {
        $cliente = $this->crearCliente();
        $this->crearCategoria('Redes');
        $this->crearCategoria(ClasificacionHelper::CATEGORIA_PARAGUAS);

        $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Solo ver qué tiene',
            'descripcion' => 'Que me digan qué tiene la red',
            'intencion' => 'diagnosticar',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
        ])
            ->assertStatus(201)
            ->assertJsonPath('intencion', 'diagnosticar')
            ->assertJsonPath('categoria', 'Redes')
            ->assertJsonPath('clasificacion_pendiente', false);

        $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Tendido de red',
            'descripcion' => 'Puntos de red en el lobby',
            'intencion' => 'instalar',
            'sintoma' => 'red',
            'ubicacion' => $this->ubicacionDemo(),
        ])
            ->assertStatus(201)
            ->assertJsonPath('intencion', 'instalar')
            ->assertJsonPath('categoria', 'Redes')
            ->assertJsonPath('clasificacion_pendiente', false);

        $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Asesoría suelta',
            'descripcion' => 'No encaja en las opciones',
            'intencion' => 'asesoria',
            'sintoma' => 'otro',
            'ubicacion' => $this->ubicacionDemo(),
        ])
            ->assertStatus(201)
            ->assertJsonPath('intencion', 'asesoria')
            ->assertJsonPath('categoria', ClasificacionHelper::CATEGORIA_PARAGUAS)
            ->assertJsonPath('clasificacion_pendiente', true);
    }

    public function test_publicar_sin_intencion_o_sin_sintoma_se_rechaza(): void
    {
        $cliente = $this->crearCliente();

        $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Sin intención',
            'descripcion' => 'Falta elegir',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
        ])->assertStatus(422);

        $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Instalar',
            'descripcion' => 'Falta la razón',
            'intencion' => 'instalar',
            'ubicacion' => $this->ubicacionDemo(),
        ])->assertStatus(422);
    }

    public function test_publicar_sin_cobertura_y_con_cobertura(): void
    {
        $cliente = $this->crearCliente();
        $redes = $this->crearCategoria('Redes');

        $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Sin cobertura',
            'descripcion' => 'Nadie cubre',
            'categoria_id' => $redes->id,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
        ])
            ->assertStatus(201)
            ->assertJsonPath('sin_cobertura', true);

        [$empresa] = $this->crearEmpresa();
        $this->vincularCobertura($empresa->perfil_proveedor_id, [['arreglar', 'sin_internet']]);

        $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Con cobertura',
            'descripcion' => 'Ahora sí hay',
            'categoria_id' => $redes->id,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
        ])
            ->assertStatus(201)
            ->assertJsonPath('sin_cobertura', false);
    }

    public function test_mercado_muestra_todas_y_marca_cobertura_y_filtra(): void
    {
        $cliente = $this->crearCliente();
        [$empresa] = $this->crearEmpresa();
        $redes = $this->crearCategoria('Redes');
        $hardware = $this->crearCategoria('Hardware');

        $this->vincularCobertura($empresa->perfil_proveedor_id, [['arreglar', 'sin_internet']]);

        $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Sin red',
            'descripcion' => 'Falla',
            'categoria_id' => $redes->id,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
        ])->assertStatus(201);

        $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'PC rota',
            'descripcion' => 'No enciende',
            'categoria_id' => $hardware->id,
            'intencion' => 'arreglar',
            'sintoma' => 'no_enciende',
            'ubicacion' => $this->ubicacionDemo(),
        ])->assertStatus(201);

        $todas = $this->actingAs($empresa, 'sanctum')
            ->getJson('/api/v1/proveedor/solicitudes')
            ->assertStatus(200)
            ->json('solicitudes');

        $this->assertEqualsCanonicalizing(['Redes', 'Hardware'], array_column($todas, 'categoria'));
        $cubiertas = array_values(array_filter($todas, fn ($item) => $item['cubre'] === true));
        $this->assertSame(['Redes'], array_column($cubiertas, 'categoria'));

        $filtradas = $this->actingAs($empresa, 'sanctum')
            ->getJson('/api/v1/proveedor/solicitudes?sintomas[]=no_enciende')
            ->assertStatus(200)
            ->json('solicitudes');
        $this->assertCount(1, $filtradas);
        $this->assertSame('Hardware', $filtradas[0]['categoria']);
    }

    public function test_aviso_nueva_y_cotizacion_se_disparan(): void
    {
        $cliente = $this->crearCliente('cliente.aviso@example.com');
        [$empresa] = $this->crearEmpresa();
        $redes = $this->crearCategoria('Redes');
        $this->vincularCobertura($empresa->perfil_proveedor_id, [['arreglar', 'sin_internet']]);

        $mock = Mockery::mock(AvisosService::class)->makePartial();
        $mock->shouldReceive('avisoSolicitudNueva')
            ->once()
            ->withArgs(fn ($correo, $titulo, $pedido) => str_contains($pedido, '·') && $correo !== '')
            ->andReturn(new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, 'test'));
        $mock->shouldReceive('avisoCotizacionEnviada')
            ->once()
            ->withArgs(fn ($correoCliente) => $correoCliente === 'cliente.aviso@example.com')
            ->andReturn(new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, 'test'));
        $this->app->instance(AvisosService::class, $mock);

        $solId = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Sin wifi',
            'descripcion' => 'No conecta',
            'categoria_id' => $redes->id,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
        ])->assertStatus(201)->json('id');

        $this->actingAs($empresa, 'sanctum')->postJson("/api/v1/solicitudes/{$solId}/aceptar")->assertStatus(200);
        $this->actingAs($empresa, 'sanctum')->postJson("/api/v1/solicitudes/{$solId}/cotizar", [
            'descripcion' => 'A',
            'costo_mxn' => 100,
            'condiciones' => 'ok',
        ])->assertStatus(201);
    }

    public function test_ficha_minima_equipo_y_expediente(): void
    {
        $cliente = $this->crearCliente();
        [$empresa, $tecnico] = $this->crearEmpresa();
        $categoria = $this->crearCategoria('Redes');
        $this->vincularCategoria($empresa->perfil_proveedor_id, $categoria->id);

        $equipoId = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/equipos', [
            'nombre' => 'Laptop almacén',
            'tipo' => TipoEquipoComputo::Laptop->value,
            'marca' => 'Lenovo',
            'modelo' => 'E14',
        ])->assertStatus(201)
            ->assertJsonPath('tipo', 'laptop')
            ->assertJsonPath('marca', 'Lenovo')
            ->json('id');

        $solRes = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'No enciende',
            'descripcion' => 'La laptop del almacén',
            'categoria_id' => $categoria->id,
            'intencion' => 'arreglar',
            'sintoma' => 'no_enciende',
            'equipo_ids' => [$equipoId],
            'fotos' => [['url' => '/uploads/falla.jpg', 'public_id' => 'falla']],
            'ubicacion' => $this->ubicacionDemo(),
        ])->assertStatus(201)
            ->assertJsonPath('equipos.0.estado', 'en_mantenimiento')
            ->assertJsonPath('fotos.0.url', '/uploads/falla.jpg');

        $solId = $solRes->json('id');
        $this->actingAs($empresa, 'sanctum')->postJson("/api/v1/solicitudes/{$solId}/aceptar")->assertStatus(200);
        $cotId = $this->actingAs($empresa, 'sanctum')->postJson("/api/v1/solicitudes/{$solId}/cotizar", [
            'descripcion' => 'Visita',
            'costo_mxn' => 800,
            'condiciones' => 'alcance',
        ])->assertStatus(201)->json('id');
        $srvId = $this->actingAs($cliente, 'sanctum')->postJson("/api/v1/cotizaciones/{$cotId}/elegir")->assertStatus(200)->json('id');

        // Simulamos cierre del servicio (Oleada 3) para verificar ficha de equipo
        Servicio::where('id', $srvId)->update(['estado' => EstadoServicio::Cerrado->value]);
        Solicitud::where('id', $solId)->update(['estado' => EstadoSolicitud::Cerrada->value]);
        EquipoComputo::where('id', $equipoId)->update(['estado' => EstadoEquipoComputo::Activo->value]);
        HistorialServicio::create([
            'servicio_id' => $srvId,
            'tecnico_usuario_id' => $tecnico->id,
            'descripcion' => 'Listo',
            'tipo' => TipoHistorial::Mantenimiento->value,
            'fecha' => now(),
        ]);

        $this->actingAs($cliente, 'sanctum')
            ->getJson("/api/v1/equipos/{$equipoId}")
            ->assertStatus(200)
            ->assertJsonPath('tipo', 'laptop')
            ->assertJsonPath('estado', 'activo')
            ->assertJsonCount(1, 'historial')
            ->assertJsonPath('historial.0.tipo_informe', 'mantenimiento');
    }

    public function test_ficha_confianza_solo_promedio_manual_e_ignora_automatico(): void
    {
        $cliente = $this->crearCliente();
        [$empresa] = $this->crearEmpresa();
        $categoria = $this->crearCategoria('Redes');
        $this->vincularCategoria($empresa->perfil_proveedor_id, $categoria->id);

        // Primer servicio cerrado con calificación automática (4.5) y manual (5.0)
        $sol1 = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Primera',
            'descripcion' => 'D1',
            'categoria_id' => $categoria->id,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
        ])->assertStatus(201)->json('id');
        $this->actingAs($empresa, 'sanctum')->postJson("/api/v1/solicitudes/{$sol1}/aceptar")->assertStatus(200);
        $cot1 = $this->actingAs($empresa, 'sanctum')->postJson("/api/v1/solicitudes/{$sol1}/cotizar", [
            'descripcion' => 'A',
            'costo_mxn' => 500,
            'condiciones' => 'ok',
        ])->assertStatus(201)->json('id');
        $srv1 = $this->actingAs($cliente, 'sanctum')->postJson("/api/v1/cotizaciones/{$cot1}/elegir")->assertStatus(200)->json('id');
        Servicio::where('id', $srv1)->update(['estado' => EstadoServicio::Cerrado->value]);
        Solicitud::where('id', $sol1)->update(['estado' => EstadoSolicitud::Cerrada->value]);

        // Calificación automática 4.5 debe ser ignorada
        Calificacion::create([
            'servicio_id' => $srv1,
            'lado' => LadoCalificacion::Cliente->value,
            'valor' => 4.5,
            'es_automatica' => true,
        ]);

        // Segunda solicitud y cotización
        $sol2 = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Otra',
            'descripcion' => 'Otra',
            'categoria_id' => $categoria->id,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
        ])->assertStatus(201)->json('id');
        $this->actingAs($empresa, 'sanctum')->postJson("/api/v1/solicitudes/{$sol2}/aceptar")->assertStatus(200);
        $this->actingAs($empresa, 'sanctum')->postJson("/api/v1/solicitudes/{$sol2}/cotizar", [
            'descripcion' => 'B',
            'costo_mxn' => 100,
            'condiciones' => 'ok',
        ])->assertStatus(201);

        $this->actingAs($cliente, 'sanctum')
            ->getJson("/api/v1/solicitudes/{$sol2}/cotizaciones")
            ->assertStatus(200)
            ->assertJsonPath('0.promedio_manual', null)
            ->assertJsonPath('0.n_calificaciones_manuales', 0);

        // Reemplazamos con calificación manual 5
        Calificacion::where('servicio_id', $srv1)->delete();
        Calificacion::create([
            'servicio_id' => $srv1,
            'lado' => LadoCalificacion::Cliente->value,
            'valor' => 5,
            'comentario' => 'Bien',
            'es_automatica' => false,
        ]);

        $this->actingAs($cliente, 'sanctum')
            ->getJson("/api/v1/solicitudes/{$sol2}/cotizaciones")
            ->assertStatus(200)
            ->assertJsonPath('0.promedio_manual', 5)
            ->assertJsonPath('0.n_calificaciones_manuales', 1)
            ->assertJsonPath('0.servicios_cerrados_con_cliente', 1)
            ->assertJsonPath('0.categorias', ['Redes']);
    }

    public function test_plazo_invalido_se_rechaza_y_plazo_modalidad_se_guardan(): void
    {
        $cliente = $this->crearCliente();
        [$empresa] = $this->crearEmpresa();
        $categoria = $this->crearCategoria('Redes');

        $solId = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Remoto',
            'descripcion' => 'D',
            'categoria_id' => $categoria->id,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
        ])->assertStatus(201)->json('id');

        $this->actingAs($empresa, 'sanctum')->postJson("/api/v1/solicitudes/{$solId}/aceptar")->assertStatus(200);

        $this->actingAs($empresa, 'sanctum')->postJson("/api/v1/solicitudes/{$solId}/cotizar", [
            'descripcion' => 'A',
            'costo_mxn' => 10,
            'condiciones' => 'ok',
            'plazo_inicio_horas' => 12,
        ])->assertStatus(422);

        $this->actingAs($empresa, 'sanctum')->postJson("/api/v1/solicitudes/{$solId}/cotizar", [
            'descripcion' => 'Remoto',
            'costo_mxn' => 10,
            'condiciones' => 'alcance',
            'plazo_inicio_horas' => 72,
            'modalidad' => 'remoto',
        ])->assertStatus(201)
            ->assertJsonPath('plazo_inicio_horas', 72)
            ->assertJsonPath('modalidad', 'remoto');
    }

    public function test_historial_propio_y_acotado_y_retirar_participacion(): void
    {
        $cliente = $this->crearCliente();
        [$empresa, $tecnico] = $this->crearEmpresa('Nortec');
        $categoria = $this->crearCategoria('Redes');

        // Sin servicio activo -> 403 en historial cliente
        $this->actingAs($empresa, 'sanctum')
            ->getJson("/api/v1/clientes/{$cliente->perfil_cliente_id}/historial")
            ->assertStatus(403)
            ->assertExactJson(['detail' => 'Sin servicio activo no hay acceso al historial de ese cliente']);

        $solId = $this->actingAs($cliente, 'sanctum')->postJson('/api/v1/solicitudes', [
            'titulo' => 'Falla',
            'descripcion' => 'D',
            'categoria_id' => $categoria->id,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'ubicacion' => $this->ubicacionDemo(),
        ])->assertStatus(201)->json('id');

        $partId = $this->actingAs($empresa, 'sanctum')
            ->postJson("/api/v1/solicitudes/{$solId}/aceptar")
            ->assertStatus(200)
            ->json('id');

        // Cliente puede retirar participación aceptada sin cotizar
        $this->actingAs($cliente, 'sanctum')
            ->postJson("/api/v1/participaciones/{$partId}/retirar")
            ->assertStatus(200)
            ->assertJsonPath('estado', 'retirada');

        // Segundo proveedor cotiza y cliente elige -> servicio activo
        [$empresa2] = $this->crearEmpresa('Otra');
        $this->actingAs($empresa2, 'sanctum')->postJson("/api/v1/solicitudes/{$solId}/aceptar")->assertStatus(200);
        $cotId = $this->actingAs($empresa2, 'sanctum')->postJson("/api/v1/solicitudes/{$solId}/cotizar", [
            'descripcion' => 'V',
            'costo_mxn' => 300,
            'condiciones' => 'ok',
        ])->assertStatus(201)->json('id');
        $this->actingAs($cliente, 'sanctum')->postJson("/api/v1/cotizaciones/{$cotId}/elegir")->assertStatus(200);

        $this->actingAs($cliente, 'sanctum')
            ->getJson('/api/v1/historial')
            ->assertStatus(200)
            ->assertJsonCount(1)
            ->assertJsonPath('0.proveedor', 'Otra');

        $this->actingAs($empresa2, 'sanctum')
            ->getJson("/api/v1/clientes/{$cliente->perfil_cliente_id}/historial")
            ->assertStatus(200)
            ->assertExactJson([]);
    }
}
