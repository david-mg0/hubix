<?php

namespace Tests\Feature\Servicios;

use App\Enums\CategoriaReclamacion;
use App\Enums\CodigoMarca;
use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoReclamacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\TipoMarca;
use App\Models\Auditoria;
use App\Models\Cotizacion;
use App\Models\Participacion;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Reclamacion;
use App\Models\Sancion;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\Ubicacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTrabajosTest extends TestCase
{
    use RefreshDatabase;
    use ServiciosFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->desactivarGeocoding();
    }

    private function armarServicioDirecto(
        $cliente,
        $proveedor,
        $categoria,
        string $titulo = 'Caso de prueba',
        EstadoSolicitud $estadoSolicitud = EstadoSolicitud::Asignada,
        EstadoServicio $estadoServicio = EstadoServicio::Pendiente,
        $tecnico = null,
    ): array {
        $solicitud = Solicitud::create([
            'perfil_cliente_id' => $cliente->perfil_cliente_id,
            'categoria_id' => $categoria->id,
            'titulo' => $titulo,
            'descripcion' => 'Equipo sin red',
            'estado' => $estadoSolicitud->value,
            'datos_cerrados' => true,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'creado_en' => now(),
        ]);

        Ubicacion::create([
            'calle_numero' => 'Av. Revolución 1000',
            'colonia' => 'Zona Centro',
            'ciudad' => 'Tijuana',
            'estado' => 'Baja California',
            'codigo_postal' => '22000',
            'solicitud_id' => $solicitud->id,
        ]);

        $part = Participacion::create([
            'solicitud_id' => $solicitud->id,
            'perfil_proveedor_id' => $proveedor->perfil_proveedor_id,
            'estado' => EstadoParticipacion::Cotizada->value,
            'aceptada_en' => now(),
        ]);

        $cot = Cotizacion::create([
            'solicitud_id' => $solicitud->id,
            'perfil_proveedor_id' => $proveedor->perfil_proveedor_id,
            'participacion_id' => $part->id,
            'descripcion' => 'Diagnóstico y reparación',
            'costo_mxn' => '1500.00',
            'condiciones' => '24 horas en sitio',
            'plazo_inicio_horas' => 24,
            'estado' => EstadoCotizacion::Aceptada->value,
            'creado_en' => now(),
        ]);

        $servicio = Servicio::create([
            'solicitud_id' => $solicitud->id,
            'cotizacion_id' => $cot->id,
            'perfil_proveedor_id' => $proveedor->perfil_proveedor_id,
            'tecnico_usuario_id' => $tecnico?->id,
            'estado' => $estadoServicio->value,
            'creado_en' => now(),
        ]);

        return [$solicitud, $servicio];
    }

    public function test_abrir_reclamacion_permisos_y_validaciones(): void
    {
        $cliente = $this->crearCliente();
        [$empresa, $tecnico] = $this->crearEmpresa();
        $admin = $this->crearAdminPlataforma();
        $categoria = $this->crearCategoria();

        [$_solicitud, $servicio] = $this->armarServicioDirecto($cliente, $empresa, $categoria, tecnico: $tecnico);

        // Cliente abre reclamación sin cambiar estado del servicio
        $this->actingAs($cliente, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicio->id}/reclamaciones", [
                'categoria' => CategoriaReclamacion::SinIniciar->value,
                'motivo' => 'No arrancó',
            ])
            ->assertCreated()
            ->assertJsonPath('estado', 'abierta')
            ->assertJsonPath('lado', 'cliente');

        $servicio->refresh();
        $this->assertSame(EstadoServicio::Pendiente, $servicio->estado);

        // Administrativo proveedor abre reclamación
        $this->actingAs($empresa, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicio->id}/reclamaciones", [
                'categoria' => CategoriaReclamacion::AlcanceDistinto->value,
                'motivo' => 'Pidieron otra cosa',
            ])
            ->assertCreated()
            ->assertJsonPath('reclamante_usuario_id', $empresa->id)
            ->assertJsonPath('lado', 'proveedor');

        // Técnico no abre reclamación -> 403
        $this->actingAs($tecnico, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicio->id}/reclamaciones", [
                'categoria' => CategoriaReclamacion::SinIniciar->value,
                'motivo' => 'No arrancó',
            ])
            ->assertForbidden();

        // Admin no abre de oficio -> 403
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicio->id}/reclamaciones", [
                'categoria' => CategoriaReclamacion::SinIniciar->value,
                'motivo' => 'Oficio',
            ])
            ->assertForbidden();

        // Sin motivo -> 422
        $this->actingAs($cliente, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicio->id}/reclamaciones", [
                'categoria' => CategoriaReclamacion::SinIniciar->value,
                'motivo' => '   ',
            ])
            ->assertUnprocessable();

        // Sin categoría -> 422
        $this->actingAs($cliente, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicio->id}/reclamaciones", [
                'motivo' => 'Falta categoría',
            ])
            ->assertUnprocessable();
    }

    public function test_varias_abiertas_mismo_servicio_y_cerrar_sin_marca_ni_reabrir(): void
    {
        $cliente = $this->crearCliente();
        [$empresa, $tecnico] = $this->crearEmpresa();
        $admin = $this->crearAdminPlataforma();
        $categoria = $this->crearCategoria();

        [$solicitud, $servicio] = $this->armarServicioDirecto($cliente, $empresa, $categoria, tecnico: $tecnico);

        $r1 = $this->actingAs($cliente, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicio->id}/reclamaciones", [
                'categoria' => CategoriaReclamacion::SinIniciar->value,
                'motivo' => 'Uno',
            ])->assertCreated()->json('id');

        $this->actingAs($cliente, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicio->id}/reclamaciones", [
                'categoria' => CategoriaReclamacion::EstancadoEnCurso->value,
                'motivo' => 'Dos',
            ])->assertCreated();

        $this->actingAs($empresa, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicio->id}/reclamaciones", [
                'categoria' => CategoriaReclamacion::AlcanceDistinto->value,
                'motivo' => 'Tres',
            ])->assertCreated();

        $exp = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/admin/trabajos/{$solicitud->id}")
            ->assertOk();
        $exp->assertJsonCount(3, 'reclamaciones');

        // Cerrar sin marca
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/trabajos/{$solicitud->id}/reclamaciones/{$r1}/cerrar", [
                'desenlace' => 'sin_marca',
            ])
            ->assertOk();

        $this->assertSame(EstadoReclamacion::Cerrada, Reclamacion::find($r1)->estado);
        $this->assertSame(0, Sancion::count());

        // No reabrir -> 409
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/trabajos/{$solicitud->id}/reclamaciones/{$r1}/cerrar", [
                'desenlace' => 'sin_marca',
            ])
            ->assertStatus(409);
    }

    public function test_cerrar_con_marca_rn011_y_marcas_del_caso(): void
    {
        $cliente = $this->crearCliente();
        [$empresa, $tecnico] = $this->crearEmpresa();
        $admin = $this->crearAdminPlataforma();
        $categoria = $this->crearCategoria();

        [$solicitud, $servicio] = $this->armarServicioDirecto($cliente, $empresa, $categoria, tecnico: $tecnico);

        $recId = $this->actingAs($cliente, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicio->id}/reclamaciones", [
                'categoria' => CategoriaReclamacion::SinIniciar->value,
                'motivo' => 'No arrancó',
            ])->assertCreated()->json('id');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/trabajos/{$solicitud->id}/reclamaciones/{$recId}/cerrar", [
                'desenlace' => 'con_marca',
                'tipo' => TipoMarca::Advertencia->value,
                'codigo' => CodigoMarca::ServicioSinIniciar->value,
                'descripcion' => 'Sigue en pendiente',
                'perfil_afectado' => 'proveedor',
            ])
            ->assertOk()
            ->assertJsonCount(1, 'marcas')
            ->assertJsonPath('marcas.0.reclamacion_id', $recId)
            ->assertJsonPath('marcas.0.servicio_id', $servicio->id);

        $perfil = PerfilProveedor::find($empresa->perfil_proveedor_id);
        $this->assertSame(0, (int) $perfil->conteo_marcas);
        $this->assertSame(1, (int) $perfil->advertencias_ciclo);

        // Código que no aplica al proveedor -> 422
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/trabajos/{$solicitud->id}/marcas", [
                'tipo' => TipoMarca::Advertencia->value,
                'codigo' => CodigoMarca::AlcanceDistintoSolicitud->value,
                'descripcion' => 'No aplica al proveedor',
                'perfil_afectado' => 'proveedor',
            ])
            ->assertUnprocessable();

        // reiteracion_vencimiento_24h no desde Trabajos -> 422
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/trabajos/{$solicitud->id}/marcas", [
                'tipo' => TipoMarca::Advertencia->value,
                'codigo' => CodigoMarca::ReiteracionVencimiento24h->value,
                'descripcion' => 'No es hecho del servicio',
                'perfil_afectado' => 'proveedor',
            ])
            ->assertUnprocessable();

        // Tres sanciones bloquean el perfil
        foreach ([1, 2, 3] as $i) {
            $this->actingAs($admin, 'sanctum')
                ->postJson("/api/v1/admin/trabajos/{$solicitud->id}/marcas", [
                    'tipo' => TipoMarca::Sancion->value,
                    'codigo' => CodigoMarca::ServicioSinIniciar->value,
                    'descripcion' => "Incidente {$i}",
                    'perfil_afectado' => 'proveedor',
                ])
                ->assertCreated();
        }

        $perfil->refresh();
        $this->assertSame(3, (int) $perfil->conteo_marcas);
        $this->assertTrue((bool) $perfil->bloqueado);

        // Abuso uso_indebido_reclamacion al cliente
        $rec2 = $this->actingAs($cliente, 'sanctum')
            ->postJson("/api/v1/servicios/{$servicio->id}/reclamaciones", [
                'categoria' => CategoriaReclamacion::SinIniciar->value,
                'motivo' => 'Texto',
            ])->assertCreated()->json('id');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/trabajos/{$solicitud->id}/reclamaciones/{$rec2}/cerrar", [
                'desenlace' => 'con_marca',
                'tipo' => TipoMarca::Advertencia->value,
                'codigo' => CodigoMarca::UsoIndebidoReclamacion->value,
                'descripcion' => 'Abrió el trámite sin fundamento',
                'perfil_afectado' => 'cliente',
            ])
            ->assertOk();

        $perfilCli = PerfilCliente::find($cliente->perfil_cliente_id);
        $this->assertSame(1, (int) $perfilCli->advertencias_ciclo);
    }

    public function test_historial_acotado_solo_con_tramite_o_marca_y_filtros(): void
    {
        $cliente = $this->crearCliente();
        [$empresa, $tecnico] = $this->crearEmpresa();
        $admin = $this->crearAdminPlataforma();
        $categoria = $this->crearCategoria();

        // Solo solicitud
        $solAbierta = Solicitud::create([
            'perfil_cliente_id' => $cliente->perfil_cliente_id,
            'categoria_id' => $categoria->id,
            'titulo' => 'Solo solicitud',
            'descripcion' => 'Desc',
            'estado' => EstadoSolicitud::Abierta->value,
            'datos_cerrados' => false,
            'intencion' => 'arreglar',
            'sintoma' => 'sin_internet',
            'creado_en' => now(),
        ]);

        // Servicio cerrado previo
        [$_sCerrada, $srvCerrado] = $this->armarServicioDirecto(
            $cliente,
            $empresa,
            $categoria,
            'Servicio cerrado previo',
            EstadoSolicitud::Cerrada,
            EstadoServicio::Cerrado,
            $tecnico,
        );

        // Servicio en curso sin trámite
        [$solSinTramite, $_srvSinTramite] = $this->armarServicioDirecto(
            $cliente,
            $empresa,
            $categoria,
            'Servicio en curso sin trámite',
            EstadoSolicitud::Asignada,
            EstadoServicio::EnCurso,
            $tecnico,
        );

        // Servicio con reclamación
        [$solConReclamo, $srvConReclamo] = $this->armarServicioDirecto(
            $cliente,
            $empresa,
            $categoria,
            'Servicio con reclamación',
            EstadoSolicitud::Asignada,
            EstadoServicio::Pendiente,
            $tecnico,
        );
        Reclamacion::create([
            'servicio_id' => $srvConReclamo->id,
            'reclamante_usuario_id' => $cliente->id,
            'categoria' => CategoriaReclamacion::SinIniciar->value,
            'motivo' => 'No inició',
            'estado' => EstadoReclamacion::Abierta->value,
            'creada_en' => now(),
        ]);

        // Sin trámite -> historial_perfiles = null
        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/admin/trabajos/{$solSinTramite->id}")
            ->assertOk()
            ->assertJsonPath('historial_perfiles', null);

        // Con reclamación -> historial_perfiles != null + evento consulta_historial en auditoria
        $expReclamo = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/admin/trabajos/{$solConReclamo->id}")
            ->assertOk();
        $idsCliente = collect($expReclamo->json('historial_perfiles.cliente'))->pluck('servicio_id')->all();
        $this->assertContains($srvCerrado->id, $idsCliente);
        $this->assertNotContains($srvConReclamo->id, $idsCliente);
        $this->assertTrue(Auditoria::where('accion', 'consulta_historial')->where('entidad_id', $solConReclamo->id)->exists());

        // Filtros de listar trabajos
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/trabajos?etapa=solicitud')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.solicitud_id', $solAbierta->id);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/trabajos?cierre=cerrado')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.titulo', 'Servicio cerrado previo');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/trabajos?reclamacion=abierta')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.titulo', 'Servicio con reclamación');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/trabajos?q=ana')
            ->assertOk()
            ->assertJsonCount(4);
    }

    public function test_trabajos_sin_token_401_y_otro_rol_403(): void
    {
        $this->getJson('/api/v1/admin/trabajos')->assertUnauthorized();

        $cliente = $this->crearCliente();
        $this->actingAs($cliente, 'sanctum')
            ->getJson('/api/v1/admin/trabajos')
            ->assertForbidden();
    }
}
