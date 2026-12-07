<?php

namespace Tests\Feature\Mercado;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\TipoPerfilCliente;
use App\Enums\TipoPerfilProveedor;
use App\Models\CategoriaServicio;
use App\Models\Cotizacion;
use App\Models\Participacion;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Services\Mercado\SolicitudesActivasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SolicitudesActivasTest extends TestCase
{
    use RefreshDatabase;

    public function test_sin_trabajo_activo(): void
    {
        $perfil = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::Empresa->value,
            'nombre_comercial' => 'X',
            'descripcion' => 'Y',
        ]);

        $service = app(SolicitudesActivasService::class);
        $this->assertFalse($service->perfilTieneSolicitudesActivas(perfilProveedorId: $perfil->id));
    }

    public function test_servicio_activo_cuenta(): void
    {
        $perfilProveedor = PerfilProveedor::create([
            'tipo' => TipoPerfilProveedor::Empresa->value,
            'nombre_comercial' => 'X',
            'descripcion' => 'Y',
        ]);
        $perfilCliente = PerfilCliente::create(['tipo' => TipoPerfilCliente::Persona->value]);
        $categoria = CategoriaServicio::create(['nombre' => 'Redes']);

        $solicitud = Solicitud::create([
            'perfil_cliente_id' => $perfilCliente->id,
            'categoria_id' => $categoria->id,
            'titulo' => 'T',
            'descripcion' => 'D',
            'estado' => EstadoSolicitud::Asignada->value,
            'intencion' => 'arreglar',
        ]);
        $participacion = Participacion::create([
            'solicitud_id' => $solicitud->id,
            'perfil_proveedor_id' => $perfilProveedor->id,
            'estado' => EstadoParticipacion::Cotizada->value,
        ]);
        $cotizacion = Cotizacion::create([
            'solicitud_id' => $solicitud->id,
            'perfil_proveedor_id' => $perfilProveedor->id,
            'participacion_id' => $participacion->id,
            'descripcion' => 'C',
            'costo_mxn' => 1,
            'condiciones' => 'OK',
            'estado' => EstadoCotizacion::Aceptada->value,
        ]);
        Servicio::create([
            'solicitud_id' => $solicitud->id,
            'cotizacion_id' => $cotizacion->id,
            'perfil_proveedor_id' => $perfilProveedor->id,
            'estado' => EstadoServicio::Pendiente->value,
        ]);

        $service = app(SolicitudesActivasService::class);
        $this->assertSame(1, $service->contarSolicitudesActivasPerfil(perfilProveedorId: $perfilProveedor->id));
    }

    public function test_cliente_solicitud_abierta_cuenta(): void
    {
        $perfilCliente = PerfilCliente::create(['tipo' => TipoPerfilCliente::Persona->value]);
        $categoria = CategoriaServicio::create(['nombre' => 'Redes']);
        Solicitud::create([
            'perfil_cliente_id' => $perfilCliente->id,
            'categoria_id' => $categoria->id,
            'titulo' => 'Abierta',
            'descripcion' => 'D',
            'estado' => EstadoSolicitud::Abierta->value,
            'intencion' => 'arreglar',
        ]);

        $service = app(SolicitudesActivasService::class);
        $this->assertSame(1, $service->contarSolicitudesActivasPerfil(perfilClienteId: $perfilCliente->id));
    }
}
