<?php

namespace App\Services\Servicios;

use App\Enums\CategoriaReclamacion;
use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoReclamacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\FuncionProveedor;
use App\Enums\LadoCalificacion;
use App\Enums\ModalidadServicio;
use App\Enums\TipoCuenta;
use App\Enums\TipoHistorial;
use App\Models\Calificacion;
use App\Models\CategoriaServicio;
use App\Models\Cotizacion;
use App\Models\EquipoComputo;
use App\Models\HistorialServicio;
use App\Models\Participacion;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Reclamacion;
use App\Models\Reporte;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\SolicitudEquipo;
use App\Models\Ubicacion;
use App\Models\Usuario;
use App\Services\CatalogoGeo\ReportesService;
use App\Services\CatalogoGeo\TarifasService;
use App\Services\Compartido\AvisosService;
use App\Services\Compartido\PerfilesHelper;
use App\Services\Mercado\EquiposService;
use Illuminate\Support\Facades\DB;

class FlujoServiciosService
{
    public const ACTIVOS = [
        EstadoServicio::Pendiente,
        EstadoServicio::EnCurso,
        EstadoServicio::PendienteHistorial,
    ];

    public const CALIFICACION_OMITIDA = '4.5';

    public function __construct(
        private readonly EquiposService $equipos,
        private readonly EvidenciasInformeService $evidencias,
        private readonly ReclamacionesService $reclamaciones,
        private readonly AvisosService $avisos,
        private readonly TarifasService $tarifas,
        private readonly ReportesService $reportes,
    ) {}

    public function obtenerServicio(Usuario $usuario, string $servicioId): array
    {
        [$servicio, $solicitud] = $this->cargar($servicioId);

        if (! $this->ladoCliente($usuario, $solicitud) && ! $this->ladoProveedor($usuario, $servicio)) {
            abort(404, 'No existe ese servicio');
        }

        $detalle = $this->detalleOut($servicio, $solicitud);
        if (PerfilesHelper::esLadoCampo($usuario)) {
            $detalle['costo_mxn'] = null;
        }

        return $detalle;
    }

    public function asignarTecnico(Usuario $usuario, string $servicioId, string $tecnicoUsuarioId): Servicio
    {
        [$servicio, $_solicitud] = $this->cargar($servicioId);

        if (! $this->ladoProveedor($usuario, $servicio) || ! PerfilesHelper::esLadoAdministrativo($usuario)) {
            abort(403, 'Solo el lado administrativo asigna técnico');
        }

        if (! in_array($servicio->estado, self::ACTIVOS, true)) {
            abort(409, 'El servicio ya no admite técnico');
        }

        if ($usuario->tipo_cuenta === TipoCuenta::Negocio) {
            if ($tecnicoUsuarioId !== $usuario->id) {
                abort(422, 'En un negocio el técnico es el administrativo de campo');
            }
            $servicio->tecnico_usuario_id = $usuario->id;
            $servicio->save();

            return $servicio;
        }

        $tecnico = Usuario::find($tecnicoUsuarioId);
        if (
            $tecnico === null
            || $tecnico->perfil_proveedor_id !== $servicio->perfil_proveedor_id
            || $tecnico->funcion !== FuncionProveedor::Tecnico
            || $tecnico->baja_procesada_en !== null
        ) {
            abort(422, 'El técnico no pertenece a este perfil');
        }

        $servicio->tecnico_usuario_id = $tecnico->id;
        $servicio->save();

        return $servicio;
    }

    public function iniciarServicio(Usuario $usuario, string $servicioId): Servicio
    {
        [$servicio, $_solicitud] = $this->cargar($servicioId);
        $this->exigirMovimiento($usuario, $servicio);

        if ($servicio->estado !== EstadoServicio::Pendiente) {
            abort(409, 'Solo un servicio pendiente pasa a en curso');
        }

        if ($servicio->tecnico_usuario_id === null) {
            if ($usuario->tipo_cuenta === TipoCuenta::Negocio) {
                $servicio->tecnico_usuario_id = $usuario->id;
            } else {
                abort(409, 'Hay que asignar un técnico antes de pasar a en curso');
            }
        }

        $servicio->estado = EstadoServicio::EnCurso->value;
        $servicio->save();

        return $servicio;
    }

    public function terminarTrabajo(Usuario $usuario, string $servicioId): Servicio
    {
        [$servicio, $_solicitud] = $this->cargar($servicioId);
        $this->exigirMovimiento($usuario, $servicio);

        if ($servicio->estado !== EstadoServicio::EnCurso) {
            abort(409, 'Solo un servicio en curso pasa a pendiente de informe');
        }

        $servicio->estado = EstadoServicio::PendienteHistorial->value;
        $servicio->save();

        return $servicio;
    }

    public function registrarInforme(Usuario $usuario, string $servicioId, array $datos): array
    {
        [$servicio, $solicitud] = $this->cargar($servicioId);
        $this->exigirMovimiento($usuario, $servicio);

        if ($servicio->estado !== EstadoServicio::PendienteHistorial) {
            abort(409, 'El informe se registra en pendiente de informe');
        }

        if ($servicio->tecnico_usuario_id === null) {
            abort(409, 'El servicio no tiene técnico');
        }

        if (HistorialServicio::where('servicio_id', $servicio->id)->exists()) {
            abort(409, 'El informe ya está registrado');
        }

        $tipo = $datos['tipo'] instanceof TipoHistorial
            ? $datos['tipo']
            : TipoHistorial::from((string) $datos['tipo']);

        $detallePieza = $tipo === TipoHistorial::CambioDePieza
            ? trim((string) ($datos['detalle_pieza'] ?? ''))
            : null;
        if ($detallePieza === '') {
            $detallePieza = null;
        }

        $fotosInput = $datos['fotos'] ?? [];

        [$informe, $fotos] = DB::transaction(function () use ($servicio, $solicitud, $datos, $tipo, $detallePieza, $fotosInput) {
            $informe = HistorialServicio::create([
                'servicio_id' => $servicio->id,
                'tecnico_usuario_id' => $servicio->tecnico_usuario_id,
                'descripcion' => trim((string) $datos['descripcion']),
                'tipo' => $tipo->value,
                'detalle_pieza' => $detallePieza,
                'fecha' => $datos['fecha'] ?? now(),
            ]);

            $fotos = $this->evidencias->guardarFotosInforme($informe, $fotosInput);

            $servicio->estado = EstadoServicio::Cerrado->value;
            $servicio->save();

            $solicitud->estado = EstadoSolicitud::Cerrada->value;
            $solicitud->save();

            $this->equipos->liberarDeSolicitud($solicitud->id);
            $this->cerrarCalificaciones($servicio);

            $cotizacion = Cotizacion::find($servicio->cotizacion_id);
            if ($cotizacion !== null) {
                $this->aplicarCierre($servicio, $cotizacion);
            }

            return [$informe, $fotos];
        });

        $equipos = $this->equiposDeSolicitud($solicitud->id);

        return [
            'id' => $informe->id,
            'servicio_id' => $informe->servicio_id,
            'tecnico_usuario_id' => $informe->tecnico_usuario_id,
            'descripcion' => $informe->descripcion,
            'tipo' => $informe->tipo?->value ?? $informe->tipo,
            'detalle_pieza' => $informe->detalle_pieza,
            'fecha' => $informe->fecha?->toJSON(),
            'fotos' => $fotos,
            'equipos' => $equipos,
        ];
    }

    public function calificar(Usuario $usuario, string $servicioId, array $datos): Calificacion
    {
        [$servicio, $solicitud] = $this->cargar($servicioId);

        if ($servicio->estado === EstadoServicio::Cancelado) {
            abort(409, 'La calificación ya no se puede cambiar');
        }

        if (! HistorialServicio::where('servicio_id', $servicio->id)->exists()) {
            abort(409, 'Califica cuando el informe esté a la vista');
        }

        if ($this->ladoCliente($usuario, $solicitud)) {
            $lado = LadoCalificacion::Cliente;
        } elseif (
            $this->ladoProveedor($usuario, $servicio)
            && (PerfilesHelper::esLadoAdministrativo($usuario) || $usuario->id === $servicio->tecnico_usuario_id)
        ) {
            $lado = LadoCalificacion::Proveedor;
        } else {
            abort(403, 'No puedes calificar este servicio');
        }

        $previa = Calificacion::where('servicio_id', $servicio->id)
            ->where('lado', $lado->value)
            ->first();

        if ($previa !== null && ! $previa->es_automatica) {
            abort(409, 'Este lado ya calificó');
        }

        $comentario = isset($datos['comentario']) && trim((string) $datos['comentario']) !== ''
            ? trim((string) $datos['comentario'])
            : null;
        $valor = number_format((float) $datos['valor'], 1, '.', '');

        if ($previa !== null) {
            $previa->valor = $valor;
            $previa->comentario = $comentario;
            $previa->es_automatica = false;
            $previa->save();

            return $previa;
        }

        return Calificacion::create([
            'servicio_id' => $servicio->id,
            'lado' => $lado->value,
            'valor' => $valor,
            'comentario' => $comentario,
            'es_automatica' => false,
        ]);
    }

    public function cancelarServicio(Usuario $usuario, string $servicioId): Servicio
    {
        [$servicio, $solicitud] = $this->cargar($servicioId);

        if (! $this->ladoCliente($usuario, $solicitud) && ! $this->ladoProveedor($usuario, $servicio)) {
            abort(404, 'No existe ese servicio');
        }

        if (! in_array($servicio->estado, [EstadoServicio::Pendiente, EstadoServicio::EnCurso], true)) {
            abort(409, 'Solo se cancela desde pendiente o en curso');
        }

        DB::transaction(function () use ($servicio, $solicitud) {
            $servicio->estado = EstadoServicio::Cancelado->value;
            $servicio->save();

            if ($solicitud->estado === EstadoSolicitud::Asignada) {
                $solicitud->estado = EstadoSolicitud::Cancelada->value;
                $solicitud->save();
            }

            Participacion::where('solicitud_id', $solicitud->id)
                ->whereIn('estado', [EstadoParticipacion::Pendiente->value, EstadoParticipacion::Aceptada->value])
                ->update(['estado' => EstadoParticipacion::Retirada->value]);

            Cotizacion::where('solicitud_id', $solicitud->id)
                ->where('estado', EstadoCotizacion::Enviada->value)
                ->update(['estado' => EstadoCotizacion::Descartada->value]);

            $this->equipos->liberarDeSolicitud($solicitud->id);
        });

        $this->avisos->avisarCancelar($solicitud, $usuario, $servicio->perfil_proveedor_id);

        return $servicio;
    }

    public function servicioOut(Servicio $servicio): array
    {
        return [
            'id' => $servicio->id,
            'solicitud_id' => $servicio->solicitud_id,
            'cotizacion_id' => $servicio->cotizacion_id,
            'perfil_proveedor_id' => $servicio->perfil_proveedor_id,
            'tecnico_usuario_id' => $servicio->tecnico_usuario_id,
            'estado' => $servicio->estado instanceof EstadoServicio
                ? $servicio->estado->publico()
                : EstadoServicio::from((string) $servicio->estado)->publico(),
            'creado_en' => $servicio->creado_en?->toJSON(),
        ];
    }

    private function detalleOut(Servicio $servicio, Solicitud $solicitud): array
    {
        $cotizacion = Cotizacion::find($servicio->cotizacion_id);
        $proveedor = PerfilProveedor::find($servicio->perfil_proveedor_id);
        $clientePerfil = PerfilCliente::find($solicitud->perfil_cliente_id);
        $categoria = CategoriaServicio::find($solicitud->categoria_id);
        $tecnico = $servicio->tecnico_usuario_id ? Usuario::find($servicio->tecnico_usuario_id) : null;
        $usuarioCli = Usuario::where('perfil_cliente_id', $solicitud->perfil_cliente_id)->first();

        $informe = HistorialServicio::where('servicio_id', $servicio->id)->first();
        $equipos = $this->equiposDeSolicitud($solicitud->id);
        $fotosSolicitud = $this->evidencias->fotosDeSolicitud($solicitud->id);

        $informeOut = null;
        if ($informe !== null) {
            $informeOut = [
                'id' => $informe->id,
                'servicio_id' => $informe->servicio_id,
                'tecnico_usuario_id' => $informe->tecnico_usuario_id,
                'descripcion' => $informe->descripcion,
                'tipo' => $informe->tipo?->value ?? $informe->tipo,
                'detalle_pieza' => $informe->detalle_pieza,
                'fecha' => $informe->fecha?->toJSON(),
                'fotos' => $this->evidencias->fotosDeInforme($informe->id),
                'equipos' => $equipos,
            ];
        }

        $calificaciones = Calificacion::where('servicio_id', $servicio->id)
            ->get()
            ->map(fn (Calificacion $c) => [
                'id' => $c->id,
                'servicio_id' => $c->servicio_id,
                'lado' => $c->lado?->value ?? $c->lado,
                'valor' => (string) $c->valor,
                'comentario' => $c->comentario,
                'es_automatica' => (bool) $c->es_automatica,
            ])
            ->values()
            ->all();

        $reclamacionesAbiertas = Reclamacion::with('reclamante')
            ->where('servicio_id', $servicio->id)
            ->where('estado', EstadoReclamacion::Abierta->value)
            ->get()
            ->map(function (Reclamacion $r) {
                $cat = $r->categoria instanceof CategoriaReclamacion
                    ? $r->categoria
                    : CategoriaReclamacion::from((string) $r->categoria);

                return [
                    'id' => $r->id,
                    'categoria' => $cat->value,
                    'categoria_etiqueta' => $cat->etiqueta(),
                    'motivo' => $r->motivo,
                    'estado' => $r->estado?->value ?? $r->estado,
                    'lado' => $r->reclamante ? $this->reclamaciones->ladoDelReclamante($r->reclamante) : 'proveedor',
                ];
            })
            ->values()
            ->all();

        $plazo = $cotizacion?->plazo_inicio_horas !== null ? (int) $cotizacion->plazo_inicio_horas : null;
        $modalidad = null;
        if ($cotizacion !== null) {
            $modalidad = $cotizacion->modalidad instanceof ModalidadServicio
                ? $cotizacion->modalidad->value
                : ($cotizacion->modalidad ?: ModalidadServicio::EnSitio->value);
        }

        $creado = $servicio->creado_en?->copy();
        $iniciaAntes = ($creado !== null && $plazo) ? $creado->copy()->addHours($plazo) : null;
        $vencido = $servicio->estado === EstadoServicio::Pendiente
            && $iniciaAntes !== null
            && now()->gt($iniciaAntes);

        $ubicacion = Ubicacion::where('solicitud_id', $solicitud->id)->first();
        $ubicacionOut = $ubicacion ? [
            'id' => $ubicacion->id,
            'calle_numero' => $ubicacion->calle_numero,
            'colonia' => $ubicacion->colonia,
            'ciudad' => $ubicacion->ciudad,
            'estado' => $ubicacion->estado,
            'codigo_postal' => $ubicacion->codigo_postal,
            'latitud' => $ubicacion->latitud !== null ? (float) $ubicacion->latitud : null,
            'longitud' => $ubicacion->longitud !== null ? (float) $ubicacion->longitud : null,
        ] : null;

        $nombreCliente = ($clientePerfil && $clientePerfil->nombre_comercial)
            ? $clientePerfil->nombre_comercial
            : ($usuarioCli?->nombre ?? 'Cliente');

        return array_merge($this->servicioOut($servicio), [
            'titulo' => $solicitud->titulo,
            'categoria' => $categoria?->nombre ?? '',
            'descripcion' => $solicitud->descripcion,
            'estado_solicitud' => $solicitud->estado?->value ?? $solicitud->estado,
            'datos_cerrados' => (bool) $solicitud->datos_cerrados,
            'costo_mxn' => $cotizacion?->costo_mxn !== null ? (string) $cotizacion->costo_mxn : null,
            'cliente' => $nombreCliente,
            'proveedor' => $proveedor?->nombre_comercial ?? 'Proveedor',
            'tecnico' => $tecnico?->nombre,
            'informe' => $informeOut,
            'calificaciones' => $calificaciones,
            'reclamacion_abierta' => $reclamacionesAbiertas[0] ?? null,
            'reclamaciones_abiertas' => $reclamacionesAbiertas,
            'plazo_inicio_horas' => $plazo,
            'modalidad' => $modalidad,
            'inicia_antes_de' => $iniciaAntes?->toJSON(),
            'vencido_sin_iniciar' => $vencido,
            'equipos' => $equipos,
            'fotos_solicitud' => $fotosSolicitud,
            'ubicacion' => $ubicacionOut,
            'intencion' => $solicitud->intencion ?: 'arreglar',
            'sintoma' => $solicitud->sintoma,
        ]);
    }

    private function cargar(string $servicioId): array
    {
        $servicio = Servicio::find($servicioId);
        $solicitud = $servicio ? Solicitud::find($servicio->solicitud_id) : null;
        if ($servicio === null || $solicitud === null) {
            abort(404, 'No existe ese servicio');
        }

        return [$servicio, $solicitud];
    }

    private function ladoCliente(Usuario $usuario, Solicitud $solicitud): bool
    {
        return $usuario->tipo_cuenta === TipoCuenta::Cliente
            && $usuario->perfil_cliente_id === $solicitud->perfil_cliente_id;
    }

    private function ladoProveedor(Usuario $usuario, Servicio $servicio): bool
    {
        return PerfilesHelper::esProveedor($usuario)
            && $usuario->perfil_proveedor_id === $servicio->perfil_proveedor_id;
    }

    private function exigirMovimiento(Usuario $usuario, Servicio $servicio): void
    {
        if (! $this->ladoProveedor($usuario, $servicio) || ! PerfilesHelper::puedeMoverServicio($usuario)) {
            abort(403, 'No puedes mover este servicio');
        }
        if (
            $usuario->funcion === FuncionProveedor::Tecnico
            && $servicio->tecnico_usuario_id !== null
            && $servicio->tecnico_usuario_id !== $usuario->id
        ) {
            abort(403, 'Este técnico no está asignado al servicio');
        }
    }

    private function cerrarCalificaciones(Servicio $servicio): void
    {
        $existentes = Calificacion::where('servicio_id', $servicio->id)
            ->pluck('lado')
            ->map(fn ($l) => $l instanceof LadoCalificacion ? $l->value : (string) $l)
            ->all();

        foreach ([LadoCalificacion::Cliente, LadoCalificacion::Proveedor] as $lado) {
            if (in_array($lado->value, $existentes, true)) {
                continue;
            }
            Calificacion::create([
                'servicio_id' => $servicio->id,
                'lado' => $lado->value,
                'valor' => self::CALIFICACION_OMITIDA,
                'comentario' => null,
                'es_automatica' => true,
            ]);
        }
    }

    private function aplicarCierre(Servicio $servicio, Cotizacion $cotizacion): void
    {
        $accion = "cierre_servicio:{$servicio->id}";
        $ya = Reporte::where('accion', $accion)
            ->where('metrica', 'comision_mxn')
            ->exists();
        if ($ya) {
            return;
        }

        $costo = (string) $cotizacion->costo_mxn;
        $pct = $this->tarifas->porcentajeComision($costo);
        $comision = number_format(round(((float) $costo * (float) $pct) / 100, 2), 2, '.', '');

        foreach ([
            ['comision_mxn', $comision],
            ['comision_pct', $pct],
            ['costo_mxn', number_format((float) $costo, 2, '.', '')],
            ['cotizacion_id', $cotizacion->id],
        ] as [$metrica, $valor]) {
            $this->reportes->registrarReporte(
                accion: $accion,
                metrica: $metrica,
                valor: $valor,
                perfilProveedorId: $servicio->perfil_proveedor_id,
            );
        }
    }

    private function equiposDeSolicitud(string $solicitudId): array
    {
        $equipoIds = SolicitudEquipo::where('solicitud_id', $solicitudId)->pluck('equipo_id')->all();
        if ($equipoIds === []) {
            return [];
        }

        return EquipoComputo::whereIn('id', $equipoIds)
            ->get()
            ->sortBy(fn (EquipoComputo $e) => mb_strtolower($e->nombre))
            ->map(fn (EquipoComputo $e) => [
                'id' => $e->id,
                'perfil_cliente_id' => $e->perfil_cliente_id,
                'nombre' => $e->nombre,
                'tipo' => $e->tipo?->value ?? ($e->tipo ?? 'otro'),
                'marca' => $e->marca,
                'modelo' => $e->modelo,
                'estado' => $e->estado?->value ?? $e->estado,
            ])
            ->values()
            ->all();
    }
}
