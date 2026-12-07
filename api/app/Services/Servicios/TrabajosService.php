<?php

namespace App\Services\Servicios;

use App\Enums\CodigoMarca;
use App\Enums\EstadoReclamacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\FuncionProveedor;
use App\Models\Calificacion;
use App\Models\CategoriaServicio;
use App\Models\Cotizacion;
use App\Models\HistorialServicio;
use App\Models\Participacion;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Reclamacion;
use App\Models\Sancion;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\Ubicacion;
use App\Models\Usuario;
use App\Services\Cuentas\MarcasService;

class TrabajosService
{
    public function __construct(
        private readonly ReclamacionesService $reclamaciones,
        private readonly MarcasService $marcas,
    ) {}

    public function listarTrabajos(
        ?string $etapa = null,
        ?string $reclamacion = null,
        ?string $cierre = null,
        ?string $marca = null,
        ?string $q = null,
    ): array {
        $grafo = $this->cargarGrafo();
        $filas = [];
        $busqueda = mb_strtolower(trim((string) ($q ?? '')));

        foreach ($grafo['solicitudes'] as $solicitud) {
            /** @var Solicitud $solicitud */
            $fila = $this->filaLista($solicitud, $grafo);

            if ($etapa !== null && $etapa !== '' && $fila['etapa'] !== $etapa) {
                continue;
            }
            if ($cierre !== null && $cierre !== '' && $fila['cierre'] !== $cierre) {
                continue;
            }
            if ($marca === 'con' && ! $fila['hay_marca']) {
                continue;
            }
            if ($marca === 'sin' && $fila['hay_marca']) {
                continue;
            }
            if ($reclamacion !== null && $reclamacion !== '') {
                $servicio = $grafo['servicio_por_solicitud'][$solicitud->id] ?? null;
                $estados = $servicio ? ($grafo['reclamaciones_por_servicio'][$servicio->id] ?? []) : [];
                $coincide = collect($estados)->contains(
                    fn (Reclamacion $r) => ($r->estado?->value ?? $r->estado) === $reclamacion
                );
                if (! $coincide) {
                    continue;
                }
            }
            if ($busqueda !== '') {
                $hay = str_contains(mb_strtolower($fila['titulo']), $busqueda)
                    || str_contains(mb_strtolower($fila['cliente']), $busqueda)
                    || str_contains(mb_strtolower($fila['categoria']), $busqueda);
                if (! $hay) {
                    continue;
                }
            }

            $filas[] = $fila;
        }

        usort($filas, function (array $a, array $b) {
            $ca = $a['creado_en'] ?? $a['solicitud_id'];
            $cb = $b['creado_en'] ?? $b['solicitud_id'];

            return $cb <=> $ca;
        });

        return $filas;
    }

    public function obtenerExpediente(string $solicitudId): array
    {
        $grafo = $this->cargarGrafo();
        /** @var Solicitud|null $solicitud */
        $solicitud = $grafo['solicitud_por_id'][$solicitudId] ?? null;
        if ($solicitud === null) {
            abort(404, 'No existe esa solicitud');
        }

        /** @var Servicio|null $servicio */
        $servicio = $grafo['servicio_por_solicitud'][$solicitud->id] ?? null;
        $reclamaciones = $servicio ? ($grafo['reclamaciones_por_servicio'][$servicio->id] ?? []) : [];
        $marcas = $servicio ? ($grafo['marcas_por_servicio'][$servicio->id] ?? []) : [];
        $verHistorial = $reclamaciones !== [] || $marcas !== [];
        $historial = $verHistorial ? $this->historialAcotado($solicitud, $servicio, $grafo) : null;

        return [
            'solicitud' => $this->solicitudOut($solicitud, $grafo),
            'participaciones' => array_map(
                fn (Participacion $p) => $this->participacionOut($p, $grafo),
                $grafo['participaciones_por_solicitud'][$solicitud->id] ?? [],
            ),
            'cotizaciones' => array_map(
                fn (Cotizacion $c) => $this->cotizacionOut($c, $grafo),
                $grafo['cotizaciones_por_solicitud'][$solicitud->id] ?? [],
            ),
            'servicio' => $servicio ? $this->servicioOut($servicio, $grafo) : null,
            'reclamaciones' => array_map(
                fn (Reclamacion $r) => $this->reclamaciones->reclamacionAOut(
                    $r,
                    $grafo['usuarios'][$r->reclamante_usuario_id] ?? null
                ),
                $reclamaciones,
            ),
            'marcas' => array_map(
                fn (Sancion $m) => $this->marcaOut($m),
                $marcas,
            ),
            'historial_perfiles' => $historial,
        ];
    }

    public function cerrarReclamacionDelCaso(
        string $solicitudId,
        string $reclamacionId,
        array $datos,
    ): array {
        $reclamacion = Reclamacion::find($reclamacionId);
        if ($reclamacion === null) {
            abort(404, 'No existe esa reclamación');
        }

        $servicio = Servicio::find($reclamacion->servicio_id);
        if ($servicio === null || $servicio->solicitud_id !== $solicitudId) {
            abort(404, 'La reclamación no pertenece a ese caso');
        }

        $this->reclamaciones->cerrarReclamacion($reclamacion, $datos);

        return $this->obtenerExpediente($solicitudId);
    }

    public function registrarMarcaDelCaso(string $solicitudId, array $datos): array
    {
        $servicio = Servicio::where('solicitud_id', $solicitudId)->first();
        if ($servicio === null) {
            abort(422, 'La marca del caso requiere un servicio');
        }

        $codigoRaw = (string) ($datos['codigo'] ?? '');
        $codigo = CodigoMarca::tryFrom($codigoRaw);
        if ($codigo === null || ! in_array($codigo, CodigoMarca::delCaso(), true)) {
            $detalle = $codigo === CodigoMarca::ReiteracionVencimiento24h
                ? 'reiteracion_vencimiento_24h no se registra desde Trabajos'
                : 'Ese código no es una marca del caso';
            abort(422, $detalle);
        }

        $afectado = $this->usuarioLado($servicio, (string) $datos['perfil_afectado']);

        $this->marcas->aplicarMarca(
            $afectado,
            [
                'tipo' => $datos['tipo'],
                'codigo' => $codigo,
                'descripcion' => $datos['descripcion'],
            ],
            $servicio->id,
        );

        return $this->obtenerExpediente($solicitudId);
    }

    private function cargarGrafo(): array
    {
        $solicitudes = Solicitud::all();
        $solicitudPorId = $solicitudes->keyBy('id')->all();
        $clientes = PerfilCliente::all()->keyBy('id')->all();
        $proveedores = PerfilProveedor::all()->keyBy('id')->all();
        $categorias = CategoriaServicio::all()->keyBy('id')->all();

        $usuarios = [];
        $usuarioCliente = [];
        $usuariosProveedor = [];
        foreach (Usuario::all() as $u) {
            $usuarios[$u->id] = $u;
            if ($u->perfil_cliente_id !== null) {
                $usuarioCliente[$u->perfil_cliente_id] = $u;
            }
            if ($u->perfil_proveedor_id !== null) {
                $usuariosProveedor[$u->perfil_proveedor_id][] = $u;
            }
        }

        $ubicacionSolicitud = [];
        foreach (Ubicacion::whereNotNull('solicitud_id')->get() as $ub) {
            $ubicacionSolicitud[$ub->solicitud_id] = $ub;
        }

        $participacionesPorSolicitud = [];
        foreach (Participacion::all() as $p) {
            $participacionesPorSolicitud[$p->solicitud_id][] = $p;
        }

        $cotizacionesPorSolicitud = [];
        foreach (Cotizacion::all() as $c) {
            $cotizacionesPorSolicitud[$c->solicitud_id][] = $c;
        }

        $servicioPorSolicitud = [];
        $serviciosPorProveedor = [];
        $serviciosPorCliente = [];
        foreach (Servicio::all() as $s) {
            $servicioPorSolicitud[$s->solicitud_id] = $s;
            $serviciosPorProveedor[$s->perfil_proveedor_id][] = $s;
            $sol = $solicitudPorId[$s->solicitud_id] ?? null;
            if ($sol !== null) {
                $serviciosPorCliente[$sol->perfil_cliente_id][] = $s;
            }
        }

        $informePorServicio = [];
        foreach (HistorialServicio::all() as $inf) {
            $informePorServicio[$inf->servicio_id] = $inf;
        }

        $calificacionesPorServicio = [];
        foreach (Calificacion::all() as $cal) {
            $calificacionesPorServicio[$cal->servicio_id][] = $cal;
        }

        $reclamacionesPorServicio = [];
        foreach (Reclamacion::all() as $rec) {
            $reclamacionesPorServicio[$rec->servicio_id][] = $rec;
        }

        $marcasPorServicio = [];
        foreach (Sancion::whereNotNull('servicio_id')->get() as $m) {
            $marcasPorServicio[$m->servicio_id][] = $m;
        }

        return [
            'solicitudes' => $solicitudes->all(),
            'solicitud_por_id' => $solicitudPorId,
            'clientes' => $clientes,
            'proveedores' => $proveedores,
            'categorias' => $categorias,
            'usuarios' => $usuarios,
            'usuario_cliente' => $usuarioCliente,
            'usuarios_proveedor' => $usuariosProveedor,
            'ubicacion_solicitud' => $ubicacionSolicitud,
            'participaciones_por_solicitud' => $participacionesPorSolicitud,
            'cotizaciones_por_solicitud' => $cotizacionesPorSolicitud,
            'servicio_por_solicitud' => $servicioPorSolicitud,
            'servicios_por_proveedor' => $serviciosPorProveedor,
            'servicios_por_cliente' => $serviciosPorCliente,
            'informe_por_servicio' => $informePorServicio,
            'calificaciones_por_servicio' => $calificacionesPorServicio,
            'reclamaciones_por_servicio' => $reclamacionesPorServicio,
            'marcas_por_servicio' => $marcasPorServicio,
        ];
    }

    private function vencidoSinIniciar(?Servicio $servicio, array $cotizaciones): bool
    {
        if ($servicio === null || $servicio->estado !== EstadoServicio::Pendiente) {
            return false;
        }

        $cotizacion = collect($cotizaciones)->first(fn (Cotizacion $c) => $c->id === $servicio->cotizacion_id);
        $plazo = $cotizacion?->plazo_inicio_horas;
        $creado = $servicio->creado_en;

        if ($creado === null || ! $plazo) {
            return false;
        }

        return now()->gt($creado->copy()->addHours((int) $plazo));
    }

    private function filaLista(Solicitud $solicitud, array $grafo): array
    {
        $cotizaciones = $grafo['cotizaciones_por_solicitud'][$solicitud->id] ?? [];
        /** @var Servicio|null $servicio */
        $servicio = $grafo['servicio_por_solicitud'][$solicitud->id] ?? null;

        if ($servicio !== null) {
            $etapa = 'servicio';
        } elseif ($cotizaciones !== []) {
            $etapa = 'cotizacion';
        } else {
            $etapa = 'solicitud';
        }

        $reclamaciones = $servicio ? ($grafo['reclamaciones_por_servicio'][$servicio->id] ?? []) : [];
        $estadoRec = null;
        if (collect($reclamaciones)->contains(fn (Reclamacion $r) => $r->estado === EstadoReclamacion::Abierta)) {
            $estadoRec = 'abierta';
        } elseif ($reclamaciones !== []) {
            $estadoRec = 'cerrada';
        }

        /** @var PerfilCliente|null $cliente */
        $cliente = $grafo['clientes'][$solicitud->perfil_cliente_id] ?? null;
        /** @var Usuario|null $usuarioCli */
        $usuarioCli = $grafo['usuario_cliente'][$solicitud->perfil_cliente_id] ?? null;
        $nombreCliente = ($cliente && $cliente->nombre_comercial)
            ? $cliente->nombre_comercial
            : ($usuarioCli?->nombre ?? 'Cliente');

        /** @var CategoriaServicio|null $categoria */
        $categoria = $grafo['categorias'][$solicitud->categoria_id] ?? null;

        $proveedorNombre = null;
        $perfilProveedorId = null;
        if ($servicio !== null) {
            $perfilProveedorId = $servicio->perfil_proveedor_id;
            $proveedorNombre = ($grafo['proveedores'][$perfilProveedorId] ?? null)?->nombre_comercial;
        } elseif ($cotizaciones !== []) {
            $perfilProveedorId = $cotizaciones[0]->perfil_proveedor_id;
            $proveedorNombre = ($grafo['proveedores'][$perfilProveedorId] ?? null)?->nombre_comercial;
        } elseif ($solicitud->dirigida_a_perfil_proveedor_id !== null) {
            $perfilProveedorId = $solicitud->dirigida_a_perfil_proveedor_id;
            $proveedorNombre = ($grafo['proveedores'][$perfilProveedorId] ?? null)?->nombre_comercial;
        }

        return [
            'solicitud_id' => $solicitud->id,
            'titulo' => $solicitud->titulo,
            'cliente' => $nombreCliente,
            'perfil_cliente_id' => $solicitud->perfil_cliente_id,
            'categoria' => $categoria?->nombre ?? '',
            'intencion' => $solicitud->intencion ?: 'arreglar',
            'sintoma' => $solicitud->sintoma,
            'etapa' => $etapa,
            'estado_solicitud' => $solicitud->estado?->value ?? $solicitud->estado,
            'cierre' => $solicitud->estado === EstadoSolicitud::Cerrada ? 'cerrado' : 'abierto',
            'estado_servicio' => $servicio ? $servicio->estado->publico() : null,
            'proveedor' => $proveedorNombre,
            'perfil_proveedor_id' => $perfilProveedorId,
            'reclamacion' => $estadoRec,
            'hay_marca' => $servicio !== null && ! empty($grafo['marcas_por_servicio'][$servicio->id]),
            'creado_en' => $solicitud->creado_en?->toJSON(),
            'vencido_sin_iniciar' => $this->vencidoSinIniciar($servicio, $cotizaciones),
        ];
    }

    private function solicitudOut(Solicitud $solicitud, array $grafo): array
    {
        $cliente = $grafo['clientes'][$solicitud->perfil_cliente_id] ?? null;
        $usuarioCli = $grafo['usuario_cliente'][$solicitud->perfil_cliente_id] ?? null;
        $nombreCliente = ($cliente && $cliente->nombre_comercial)
            ? $cliente->nombre_comercial
            : ($usuarioCli?->nombre ?? 'Cliente');
        $categoria = $grafo['categorias'][$solicitud->categoria_id] ?? null;
        /** @var Ubicacion|null $ubicacion */
        $ubicacion = $grafo['ubicacion_solicitud'][$solicitud->id] ?? null;

        return [
            'id' => $solicitud->id,
            'titulo' => $solicitud->titulo,
            'descripcion' => $solicitud->descripcion,
            'estado' => $solicitud->estado?->value ?? $solicitud->estado,
            'categoria' => $categoria?->nombre ?? '',
            'categoria_id' => $solicitud->categoria_id,
            'cliente' => $nombreCliente,
            'perfil_cliente_id' => $solicitud->perfil_cliente_id,
            'dirigida_a_perfil_proveedor_id' => $solicitud->dirigida_a_perfil_proveedor_id,
            'datos_cerrados' => (bool) $solicitud->datos_cerrados,
            'creado_en' => $solicitud->creado_en?->toJSON(),
            'clasificacion_pendiente' => (bool) $solicitud->clasificacion_pendiente,
            'intencion' => $solicitud->intencion ?: 'arreglar',
            'sintoma' => $solicitud->sintoma,
            'ubicacion' => $ubicacion ? [
                'id' => $ubicacion->id,
                'calle_numero' => $ubicacion->calle_numero,
                'colonia' => $ubicacion->colonia,
                'ciudad' => $ubicacion->ciudad,
                'estado' => $ubicacion->estado,
                'codigo_postal' => $ubicacion->codigo_postal,
            ] : null,
        ];
    }

    private function participacionOut(Participacion $item, array $grafo): array
    {
        $proveedor = $grafo['proveedores'][$item->perfil_proveedor_id] ?? null;

        return [
            'id' => $item->id,
            'perfil_proveedor_id' => $item->perfil_proveedor_id,
            'proveedor' => $proveedor?->nombre_comercial ?? '',
            'estado' => $item->estado?->value ?? $item->estado,
            'aceptada_en' => $item->aceptada_en?->toJSON(),
        ];
    }

    private function cotizacionOut(Cotizacion $item, array $grafo): array
    {
        $proveedor = $grafo['proveedores'][$item->perfil_proveedor_id] ?? null;

        return [
            'id' => $item->id,
            'perfil_proveedor_id' => $item->perfil_proveedor_id,
            'proveedor' => $proveedor?->nombre_comercial ?? '',
            'descripcion' => $item->descripcion,
            'costo_mxn' => (string) $item->costo_mxn,
            'condiciones' => $item->condiciones,
            'estado' => $item->estado?->value ?? $item->estado,
            'creado_en' => $item->creado_en?->toJSON(),
        ];
    }

    private function servicioOut(Servicio $servicio, array $grafo): array
    {
        $proveedor = $grafo['proveedores'][$servicio->perfil_proveedor_id] ?? null;
        $tecnico = $servicio->tecnico_usuario_id ? ($grafo['usuarios'][$servicio->tecnico_usuario_id] ?? null) : null;
        /** @var HistorialServicio|null $informe */
        $informe = $grafo['informe_por_servicio'][$servicio->id] ?? null;

        return [
            'id' => $servicio->id,
            'perfil_proveedor_id' => $servicio->perfil_proveedor_id,
            'proveedor' => $proveedor?->nombre_comercial ?? '',
            'tecnico_usuario_id' => $servicio->tecnico_usuario_id,
            'tecnico' => $tecnico?->nombre,
            'estado' => $servicio->estado->publico(),
            'cotizacion_id' => $servicio->cotizacion_id,
            'creado_en' => $servicio->creado_en?->toJSON(),
            'informe' => $informe ? $this->informeOut($informe, $grafo) : null,
            'calificaciones' => array_map(
                fn (Calificacion $c) => [
                    'id' => $c->id,
                    'lado' => $c->lado?->value ?? $c->lado,
                    'valor' => (string) $c->valor,
                    'comentario' => $c->comentario,
                    'es_automatica' => (bool) $c->es_automatica,
                ],
                $grafo['calificaciones_por_servicio'][$servicio->id] ?? [],
            ),
        ];
    }

    private function informeOut(HistorialServicio $informe, array $grafo): array
    {
        $tecnico = $grafo['usuarios'][$informe->tecnico_usuario_id] ?? null;

        return [
            'id' => $informe->id,
            'tecnico_usuario_id' => $informe->tecnico_usuario_id,
            'tecnico' => $tecnico?->nombre,
            'descripcion' => $informe->descripcion,
            'tipo' => $informe->tipo?->value ?? $informe->tipo,
            'detalle_pieza' => $informe->detalle_pieza,
            'fecha' => $informe->fecha?->toJSON(),
        ];
    }

    private function marcaOut(Sancion $item): array
    {
        $lado = $item->perfil_cliente_id !== null ? 'cliente' : 'proveedor';
        $codigo = $item->codigo instanceof CodigoMarca
            ? $item->codigo
            : CodigoMarca::from((string) $item->codigo);

        return [
            'id' => $item->id,
            'tipo' => $item->tipo?->value ?? $item->tipo,
            'codigo' => $codigo->value,
            'etiqueta' => $codigo->etiqueta(),
            'descripcion' => $item->descripcion,
            'perfil_afectado' => $lado,
            'servicio_id' => $item->servicio_id,
            'reclamacion_id' => $item->reclamacion_id,
            'creada_en' => $item->creada_en?->toJSON(),
        ];
    }

    private function historialAcotado(Solicitud $solicitud, ?Servicio $servicio, array $grafo): array
    {
        $actual = $servicio?->id;

        $resumenes = function (array $servicios) use ($actual, $grafo): array {
            $filas = [];
            foreach ($servicios as $item) {
                /** @var Servicio $item */
                if ($item->id === $actual) {
                    continue;
                }
                $sol = $grafo['solicitud_por_id'][$item->solicitud_id] ?? null;
                $filas[] = [
                    'servicio_id' => $item->id,
                    'solicitud_id' => $item->solicitud_id,
                    'titulo' => $sol?->titulo ?? '',
                    'estado' => $item->estado->publico(),
                    'creado_en' => $item->creado_en?->toJSON(),
                ];
            }

            usort($filas, function (array $a, array $b) {
                $ca = $a['creado_en'] ?? $a['servicio_id'];
                $cb = $b['creado_en'] ?? $b['servicio_id'];

                return $cb <=> $ca;
            });

            return $filas;
        };

        $cliente = $resumenes($grafo['servicios_por_cliente'][$solicitud->perfil_cliente_id] ?? []);
        $proveedorId = $servicio?->perfil_proveedor_id;
        $proveedor = $proveedorId ? $resumenes($grafo['servicios_por_proveedor'][$proveedorId] ?? []) : [];

        return [
            'cliente' => $cliente,
            'proveedor' => $proveedor,
        ];
    }

    private function usuarioLado(Servicio $servicio, string $lado): Usuario
    {
        if ($lado === 'cliente') {
            $solicitud = Solicitud::find($servicio->solicitud_id);
            if ($solicitud === null) {
                abort(404, 'No existe la solicitud del servicio');
            }
            $usuario = Usuario::where('perfil_cliente_id', $solicitud->perfil_cliente_id)->first();
        } else {
            $usuarios = Usuario::where('perfil_proveedor_id', $servicio->perfil_proveedor_id)->get();
            $usuario = $usuarios->first(fn (Usuario $u) => $u->funcion === FuncionProveedor::Administrativo)
                ?? $usuarios->first();
        }

        if ($usuario === null) {
            abort(404, 'No hay usuario en el perfil afectado');
        }

        return $usuario;
    }
}
