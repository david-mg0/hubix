<?php

namespace App\Services\Mercado;

use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Models\CategoriaServicio;
use App\Models\Cotizacion;
use App\Models\Evidencia;
use App\Models\Participacion;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\Ubicacion;
use App\Models\Usuario;
use App\Services\CatalogoGeo\OsmUbicacionService;
use App\Services\CatalogoGeo\ReportesService;
use App\Services\Compartido\AvisosService;
use App\Services\Compartido\ClasificacionHelper;
use App\Services\Compartido\ConfianzaService;
use App\Services\Compartido\PerfilesHelper;
use Illuminate\Support\Facades\DB;

class SolicitudesService
{
    public const PERFIL_FILTRO = '__perfil__';

    public function __construct(
        private readonly EquiposService $equipos,
        private readonly VencimientosService $vencimientos,
        private readonly ConfianzaService $confianza,
        private readonly AvisosService $avisos,
        private readonly OsmUbicacionService $osmUbicacion,
        private readonly ReportesService $reportes,
    ) {}

    public function publicar(Usuario $usuario, array $datos): Solicitud
    {
        $perfilClienteId = PerfilesHelper::exigirCliente($usuario);
        $categoria = $this->resolverCategoria($datos);
        $dirigida = $datos['dirigida_a_perfil_proveedor_id'] ?? null;

        if ($dirigida !== null) {
            $cerrado = Servicio::with('solicitud')
                ->where('perfil_proveedor_id', $dirigida)
                ->where('estado', EstadoServicio::Cerrado->value)
                ->get();

            if ($cerrado->isEmpty()) {
                abort(422, 'Solo se dirige a un proveedor con un servicio cerrado previo');
            }

            $conEsteCliente = $cerrado->first(
                fn (Servicio $s) => $s->solicitud !== null && $s->solicitud->perfil_cliente_id === $perfilClienteId
            );
            if ($conEsteCliente === null) {
                abort(422, 'Ese proveedor no está en el historial de este cliente');
            }
        }

        $sintoma = isset($datos['sintoma']) && trim((string) $datos['sintoma']) !== ''
            ? trim((string) $datos['sintoma'])
            : null;
        $pendiente = ClasificacionHelper::esClasificacionPendiente(
            $sintoma,
            (bool) ($datos['clasificacion_pendiente'] ?? false),
            (string) $datos['intencion'],
        );

        $solicitud = DB::transaction(function () use ($perfilClienteId, $categoria, $dirigida, $datos, $pendiente, $sintoma) {
            $solicitud = Solicitud::create([
                'perfil_cliente_id' => $perfilClienteId,
                'categoria_id' => $categoria->id,
                'dirigida_a_perfil_proveedor_id' => $dirigida,
                'titulo' => trim((string) $datos['titulo']),
                'descripcion' => trim((string) $datos['descripcion']),
                'estado' => EstadoSolicitud::Abierta->value,
                'datos_cerrados' => false,
                'clasificacion_pendiente' => $pendiente,
                'intencion' => (string) $datos['intencion'],
                'sintoma' => $sintoma,
                'creado_en' => now(),
            ]);

            $ubi = $datos['ubicacion'];
            $ubicacion = Ubicacion::create([
                'calle_numero' => $ubi['calle_numero'],
                'colonia' => $ubi['colonia'],
                'ciudad' => $ubi['ciudad'],
                'estado' => $ubi['estado'],
                'codigo_postal' => $ubi['codigo_postal'],
                'solicitud_id' => $solicitud->id,
            ]);
            $this->osmUbicacion->intentarGeocodificar($ubicacion);

            $this->equipos->vincularASolicitud(
                $perfilClienteId,
                $solicitud->id,
                $datos['equipo_ids'] ?? [],
            );

            $fotos = $datos['fotos'] ?? [];
            if (count($fotos) > 3) {
                abort(422, 'Máximo 3 fotos');
            }
            foreach (array_values($fotos) as $orden => $foto) {
                Evidencia::create([
                    'solicitud_id' => $solicitud->id,
                    'url' => $foto['url'],
                    'public_id' => $foto['public_id'] ?? null,
                    'orden' => $orden,
                ]);
            }

            return $solicitud;
        });

        $cobertura = $this->confianza->hayCobertura($solicitud);

        $this->reportes->registrarReporte(
            accion: "solicitud:{$solicitud->id}",
            metrica: 'publicar',
            valor: '1',
            perfilClienteId: $perfilClienteId,
        );

        if ($cobertura) {
            $this->avisos->avisarSolicitudNueva(
                $solicitud,
                $this->confianza->proveedoresDeCategoria($solicitud),
            );
        }

        $solicitud->load(['categoria', 'ubicacion', 'equipos', 'evidencias']);
        $solicitud->setAttribute('sin_cobertura', ! $cobertura);

        return $solicitud;
    }

    public function listarPropias(Usuario $usuario)
    {
        $perfilClienteId = PerfilesHelper::exigirCliente($usuario);

        return Solicitud::with(['categoria', 'ubicacion', 'equipos', 'evidencias'])
            ->where('perfil_cliente_id', $perfilClienteId)
            ->whereHas('ubicacion')
            ->whereHas('categoria')
            ->get()
            ->sortByDesc(fn (Solicitud $s) => [
                $s->creado_en !== null ? 1 : 0,
                $s->creado_en?->format('Y-m-d H:i:s.u') ?? '',
                $s->id,
            ])
            ->values();
    }

    public function cancelar(Usuario $usuario, string $solicitudId): Solicitud
    {
        $perfilClienteId = PerfilesHelper::exigirCliente($usuario);
        $solicitud = Solicitud::find($solicitudId);

        if ($solicitud === null || $solicitud->perfil_cliente_id !== $perfilClienteId) {
            abort(404, 'No existe esa solicitud');
        }
        if ($solicitud->estado !== EstadoSolicitud::Abierta) {
            abort(409, 'Solo se puede cancelar una solicitud abierta');
        }

        DB::transaction(function () use ($solicitud) {
            $solicitud->estado = EstadoSolicitud::Cancelada->value;
            $solicitud->save();

            Participacion::where('solicitud_id', $solicitud->id)
                ->whereIn('estado', [EstadoParticipacion::Pendiente->value, EstadoParticipacion::Aceptada->value])
                ->update(['estado' => EstadoParticipacion::Retirada->value]);

            Cotizacion::where('solicitud_id', $solicitud->id)
                ->where('estado', EstadoCotizacion::Enviada->value)
                ->update(['estado' => EstadoCotizacion::Descartada->value]);

            $this->equipos->liberarDeSolicitud($solicitud->id);
        });

        $solicitud->load(['categoria', 'ubicacion', 'equipos', 'evidencias']);
        if ($solicitud->categoria === null || $solicitud->ubicacion === null) {
            abort(500, 'Solicitud incompleta');
        }

        return $solicitud;
    }

    public function mercado(Usuario $usuario, ?array $intenciones = null, ?array $sintomas = null): array
    {
        $this->vencimientos->vencerAceptadas();
        $perfilProveedorId = PerfilesHelper::exigirProveedor($usuario);

        [$filtroIntenciones, $avisoInt] = $this->resolverFiltroIntenciones($perfilProveedorId, $intenciones);
        [$filtroSintomas, $avisoSym] = $this->resolverFiltroSintomas($perfilProveedorId, $sintomas);
        $avisos = array_values(array_filter([$avisoInt, $avisoSym], fn ($v) => $v !== null));

        $participaciones = Participacion::all();
        $propias = $participaciones
            ->filter(fn (Participacion $p) => $p->perfil_proveedor_id === $perfilProveedorId && $p->estado !== EstadoParticipacion::Pendiente)
            ->pluck('solicitud_id')
            ->all();

        $solicitudes = Solicitud::with(['categoria', 'ubicacion', 'equipos', 'evidencias'])
            ->where('estado', EstadoSolicitud::Abierta->value)
            ->whereHas('categoria')
            ->whereHas('ubicacion')
            ->get();

        $resultado = [];
        foreach ($solicitudes as $solicitud) {
            if (in_array($solicitud->id, $propias, true)) {
                continue;
            }
            if ($solicitud->dirigida_a_perfil_proveedor_id !== null && $solicitud->dirigida_a_perfil_proveedor_id !== $perfilProveedorId) {
                $participacionDestino = $participaciones->first(
                    fn (Participacion $p) => $p->solicitud_id === $solicitud->id
                        && $p->perfil_proveedor_id === $solicitud->dirigida_a_perfil_proveedor_id
                );
                if ($participacionDestino === null || in_array($participacionDestino->estado, [
                    EstadoParticipacion::Pendiente,
                    EstadoParticipacion::Aceptada,
                    EstadoParticipacion::Cotizada,
                ], true)) {
                    continue;
                }
            }

            if ($filtroIntenciones !== null && ! in_array($solicitud->intencion, $filtroIntenciones, true)) {
                continue;
            }
            $codigo = trim((string) ($solicitud->sintoma ?? ''));
            if ($filtroSintomas !== null && ($codigo === '' || ! in_array($codigo, $filtroSintomas, true))) {
                continue;
            }

            $dirigidaAqui = $solicitud->dirigida_a_perfil_proveedor_id === $perfilProveedorId;
            $cubre = $this->confianza->proveedorCubreSolicitud($perfilProveedorId, $solicitud) || $dirigidaAqui;

            $solicitud->setAttribute('participacion_estado', null);
            $solicitud->setAttribute('aceptada_en', null);
            $solicitud->setAttribute('costo_mxn', null);
            $solicitud->setAttribute('cubre', $cubre);
            $resultado[] = $solicitud;
        }

        usort($resultado, function (Solicitud $a, Solicitud $b) {
            $ka = [$a->creado_en !== null ? 1 : 0, $a->creado_en?->format('Y-m-d H:i:s.u') ?? '', $a->id];
            $kb = [$b->creado_en !== null ? 1 : 0, $b->creado_en?->format('Y-m-d H:i:s.u') ?? '', $b->id];

            return $kb <=> $ka;
        });

        return [
            'solicitudes' => $resultado,
            'avisos' => $avisos,
        ];
    }

    public function porCotizar(Usuario $usuario): array
    {
        $this->vencimientos->vencerAceptadas();
        $perfilProveedorId = PerfilesHelper::exigirProveedor($usuario);

        $enviadas = Cotizacion::where('perfil_proveedor_id', $perfilProveedorId)
            ->where('estado', EstadoCotizacion::Enviada->value)
            ->get()
            ->keyBy('solicitud_id');

        $participaciones = Participacion::with(['solicitud.categoria', 'solicitud.ubicacion', 'solicitud.equipos', 'solicitud.evidencias'])
            ->where('perfil_proveedor_id', $perfilProveedorId)
            ->whereIn('estado', [EstadoParticipacion::Aceptada->value, EstadoParticipacion::Cotizada->value])
            ->get();

        $resultado = [];
        foreach ($participaciones as $participacion) {
            $solicitud = $participacion->solicitud;
            if ($solicitud === null || $solicitud->estado !== EstadoSolicitud::Abierta) {
                continue;
            }
            if ($solicitud->categoria === null || $solicitud->ubicacion === null) {
                continue;
            }

            $costo = null;
            if ($participacion->estado === EstadoParticipacion::Cotizada) {
                $cotizacion = $enviadas->get($solicitud->id);
                if ($cotizacion === null) {
                    continue;
                }
                $costo = $cotizacion->costo_mxn;
            }

            $cubre = $this->confianza->proveedorCubreSolicitud($perfilProveedorId, $solicitud)
                || $solicitud->dirigida_a_perfil_proveedor_id === $perfilProveedorId;

            $solicitud->setAttribute('participacion_estado', $participacion->estado->value);
            $solicitud->setAttribute('aceptada_en', $participacion->aceptada_en);
            $solicitud->setAttribute('costo_mxn', $costo);
            $solicitud->setAttribute('cubre', $cubre);
            $resultado[] = $solicitud;
        }

        usort($resultado, function (Solicitud $a, Solicitud $b) {
            $pa = $a->getAttribute('participacion_estado') === EstadoParticipacion::Aceptada->value ? 1 : 0;
            $pb = $b->getAttribute('participacion_estado') === EstadoParticipacion::Aceptada->value ? 1 : 0;
            $aa = $a->getAttribute('aceptada_en');
            $ab = $b->getAttribute('aceptada_en');
            $ka = [$pa, $aa !== null ? 1 : 0, $aa?->format('Y-m-d H:i:s.u') ?? ''];
            $kb = [$pb, $ab !== null ? 1 : 0, $ab?->format('Y-m-d H:i:s.u') ?? ''];

            return $kb <=> $ka;
        });

        return $resultado;
    }

    public function decidir(Usuario $usuario, string $solicitudId, bool $aceptar): Participacion
    {
        $perfilProveedorId = PerfilesHelper::exigirProveedor($usuario);
        $solicitud = Solicitud::find($solicitudId);

        if ($solicitud === null || $solicitud->estado !== EstadoSolicitud::Abierta) {
            abort(404, 'No existe una solicitud abierta');
        }
        if ($solicitud->dirigida_a_perfil_proveedor_id !== null && $solicitud->dirigida_a_perfil_proveedor_id !== $perfilProveedorId) {
            abort(404, 'No existe esa solicitud');
        }

        $existente = Participacion::where('solicitud_id', $solicitud->id)
            ->where('perfil_proveedor_id', $perfilProveedorId)
            ->first();

        if ($existente !== null && $existente->estado !== EstadoParticipacion::Pendiente) {
            abort(409, 'El proveedor ya decidió sobre esta solicitud');
        }

        $nuevoEstado = $aceptar ? EstadoParticipacion::Aceptada->value : EstadoParticipacion::Rechazada->value;
        $aceptadaEn = $aceptar ? now() : null;

        if ($existente === null) {
            $participacion = Participacion::create([
                'solicitud_id' => $solicitud->id,
                'perfil_proveedor_id' => $perfilProveedorId,
                'estado' => $nuevoEstado,
                'aceptada_en' => $aceptadaEn,
            ]);
        } else {
            $participacion = $existente;
            $participacion->estado = $nuevoEstado;
            $participacion->aceptada_en = $aceptadaEn;
            $participacion->save();
        }

        if ($aceptar) {
            $solicitud->datos_cerrados = true;
            $solicitud->save();
        } else {
            $this->avisos->avisarDenegar($solicitud, $perfilProveedorId);
        }

        return $participacion;
    }

    public function retirar(Usuario $usuario, string $participacionId): Participacion
    {
        PerfilesHelper::exigirCliente($usuario);
        $participacion = Participacion::with('solicitud')->find($participacionId);

        if ($participacion === null || $participacion->solicitud === null || $participacion->solicitud->perfil_cliente_id !== $usuario->perfil_cliente_id) {
            abort(404, 'No existe esa participación');
        }
        if ($participacion->estado !== EstadoParticipacion::Aceptada) {
            abort(409, 'Solo se puede retirar una aceptación sin cotización');
        }

        $participacion->estado = EstadoParticipacion::Retirada->value;
        $participacion->save();

        return $participacion;
    }

    private function resolverCategoria(array $datos): CategoriaServicio
    {
        $sintoma = isset($datos['sintoma']) ? trim((string) $datos['sintoma']) : null;
        $pendiente = ClasificacionHelper::esClasificacionPendiente(
            $sintoma !== '' ? $sintoma : null,
            (bool) ($datos['clasificacion_pendiente'] ?? false),
            (string) $datos['intencion'],
        );
        $nombreDerivado = $pendiente
            ? ClasificacionHelper::CATEGORIA_PARAGUAS
            : (ClasificacionHelper::categoriaSugerida((string) $datos['intencion'], $sintoma) ?? ClasificacionHelper::CATEGORIA_PARAGUAS);

        if (! empty($datos['categoria_id'])) {
            $fila = CategoriaServicio::find($datos['categoria_id']);
            if ($fila !== null) {
                return $fila;
            }
        }

        if (! empty($datos['categoria']) && trim((string) $datos['categoria']) !== '') {
            $fila = CategoriaServicio::whereRaw('LOWER(nombre) = ?', [mb_strtolower(trim((string) $datos['categoria']))])->first();
            if ($fila !== null) {
                return $fila;
            }
        }

        $fila = CategoriaServicio::whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombreDerivado)])->first();
        if ($fila === null) {
            abort(422, 'La categoría derivada no existe');
        }

        return $fila;
    }

    private function resolverFiltroIntenciones(string $perfilProveedorId, ?array $intenciones): array
    {
        if (! $intenciones) {
            return [null, null];
        }
        if (in_array(self::PERFIL_FILTRO, $intenciones, true)) {
            $delPerfil = $this->confianza->intencionesDelProveedor($perfilProveedorId);
            if ($delPerfil === []) {
                return [null, 'Tu perfil no tiene tipos de trabajo; mostramos todas las intenciones.'];
            }

            return [$delPerfil, null];
        }

        return [array_values(array_unique($intenciones)), null];
    }

    private function resolverFiltroSintomas(string $perfilProveedorId, ?array $sintomas): array
    {
        if (! $sintomas) {
            return [null, null];
        }
        if (in_array(self::PERFIL_FILTRO, $sintomas, true)) {
            $pares = $this->confianza->paresRazonDelProveedor($perfilProveedorId);
            $delPerfil = array_values(array_unique(array_map(fn ($par) => $par[1], $pares)));
            if ($delPerfil === []) {
                return [null, 'Tu perfil no tiene síntomas ni encargos; mostramos todas las razones.'];
            }

            return [$delPerfil, null];
        }

        return [array_values(array_unique($sintomas)), null];
    }
}
