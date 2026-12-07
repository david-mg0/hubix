<?php

namespace Database\Seeders;

use App\Enums\CategoriaReclamacion;
use App\Enums\CodigoMarca;
use App\Enums\EstadoCotizacion;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoReclamacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\LadoCalificacion;
use App\Enums\ModalidadServicio;
use App\Enums\TipoHistorial;
use App\Enums\TipoMarca;
use App\Models\Calificacion;
use App\Models\CategoriaServicio;
use App\Models\Cotizacion;
use App\Models\HistorialServicio;
use App\Models\Participacion;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\PerfilProveedorCategoria;
use App\Models\PerfilProveedorIntencion;
use App\Models\PerfilProveedorRazon;
use App\Models\Reclamacion;
use App\Models\Sancion;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\TarifaTramo;
use App\Models\Ubicacion;
use App\Models\Usuario;
use Illuminate\Support\Carbon;
use RuntimeException;

class SeedSupport
{
    public const string DEMO_CONTRASENA = 'demo12345';

    public const string CATEGORIA_PARAGUAS = 'Soporte técnico';

    public const array CATEGORIAS_SERVICIO = [
        'Soporte técnico',
        'Redes',
        'Software',
        'Hardware',
        'Ciberseguridad',
    ];

    public const array TRAMOS_COMISION = [
        ['0.00', '1999.00', '5.00'],
        ['2000.00', '7999.00', '7.00'],
        ['8000.00', '24999.00', '8.00'],
        ['25000.00', null, '9.00'],
    ];

    private const int ADVERTENCIAS_POR_SANCION = 3;
    private const int SANCIONES_PARA_BLOQUEO = 3;
    private const string PREFIJO_SANCION_AUTOMATICA = 'Sanción automática tras tercera advertencia del ciclo.';

    private const array SINTOMA_A_CATEGORIA = [
        'no_enciende' => 'Hardware',
        'lento' => 'Software',
        'sin_internet' => 'Redes',
        'error_pantalla' => 'Software',
        'virus' => 'Ciberseguridad',
        'no_seguro' => self::CATEGORIA_PARAGUAS,
    ];

    private const array RAZON_INSTALAR_A_CATEGORIA = [
        'red' => 'Redes',
        'camaras' => 'Redes',
        'software' => 'Software',
        'pos' => 'Software',
        'otro' => self::CATEGORIA_PARAGUAS,
    ];

    private const array RAZON_ASESORIA_A_CATEGORIA = [
        'compras' => self::CATEGORIA_PARAGUAS,
        'seguridad' => 'Ciberseguridad',
        'respaldos' => self::CATEGORIA_PARAGUAS,
        'red' => 'Redes',
        'otro' => self::CATEGORIA_PARAGUAS,
    ];

    /**
     * @return array<string, mixed>
     */
    public static function cargarCatalogo(): array
    {
        $path = database_path('data/catalogo.json');
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException("No se pudo leer el catálogo en {$path}");
        }

        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        unset($data['ESP32']);

        return $data;
    }

    /**
     * Parsea la cadena serializada de UbicacionIn en catalogo.json.
     *
     * @return array{calle_numero: string, colonia: string, ciudad: string, estado: string, codigo_postal: string}
     */
    public static function parsearUbicacion(string $raw): array
    {
        preg_match_all("/(\\w+)='([^']*)'/", $raw, $matches, PREG_SET_ORDER);
        $ubi = [];
        foreach ($matches as $match) {
            $ubi[$match[1]] = $match[2];
        }

        foreach (['calle_numero', 'colonia', 'ciudad', 'estado', 'codigo_postal'] as $campo) {
            if (! isset($ubi[$campo])) {
                throw new RuntimeException("Falta el campo {$campo} en ubicación: {$raw}");
            }
        }

        return $ubi;
    }

    public static function categoriaPorNombre(string $nombre): CategoriaServicio
    {
        $existente = CategoriaServicio::whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])->first();
        if ($existente !== null) {
            return $existente;
        }

        return CategoriaServicio::create(['nombre' => $nombre]);
    }

    public static function categoriaSugerida(string $intencion, string $razon): ?string
    {
        return match ($intencion) {
            'arreglar', 'diagnosticar' => self::SINTOMA_A_CATEGORIA[$razon] ?? null,
            'instalar' => self::RAZON_INSTALAR_A_CATEGORIA[$razon] ?? null,
            'asesoria' => self::RAZON_ASESORIA_A_CATEGORIA[$razon] ?? null,
            default => null,
        };
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $pares
     * @return array<int, string>
     */
    public static function categoriasDerivadasDePares(array $pares): array
    {
        $nombres = [];
        $soloPendiente = true;

        foreach ($pares as [$intencion, $codigo]) {
            if (! in_array($codigo, ['no_seguro', 'otro'], true)) {
                $soloPendiente = false;
            }
            $sugerida = self::categoriaSugerida($intencion, $codigo);
            if ($sugerida !== null) {
                $nombres[mb_strtolower($sugerida)] = $sugerida;
            }
        }

        if ($nombres === [] || $soloPendiente) {
            $nombres[mb_strtolower(self::CATEGORIA_PARAGUAS)] = self::CATEGORIA_PARAGUAS;
        }

        $canon = [];
        foreach (self::CATEGORIAS_SERVICIO as $nombre) {
            $canon[mb_strtolower($nombre)] = $nombre;
        }

        $resultado = [];
        foreach ($nombres as $key => $nombre) {
            $resultado[] = $canon[$key] ?? $nombre;
        }

        usort($resultado, static fn (string $a, string $b): int => strcasecmp($a, $b));

        return $resultado;
    }

    /**
     * @param  array{intenciones: array<int, string>, razones: array<int, array{0: string, 1: string}>}  $cobertura
     */
    public static function guardarCoberturaProveedor(string $perfilProveedorId, array $cobertura): void
    {
        PerfilProveedorIntencion::where('perfil_proveedor_id', $perfilProveedorId)->delete();
        PerfilProveedorRazon::where('perfil_proveedor_id', $perfilProveedorId)->delete();

        $intencionesVistas = [];
        foreach ($cobertura['intenciones'] as $intencion) {
            if (isset($intencionesVistas[$intencion])) {
                continue;
            }
            $intencionesVistas[$intencion] = true;
            PerfilProveedorIntencion::create([
                'perfil_proveedor_id' => $perfilProveedorId,
                'intencion' => $intencion,
            ]);
        }

        $razonesVistas = [];
        foreach ($cobertura['razones'] as [$intencion, $codigo]) {
            $clave = "{$intencion}:{$codigo}";
            if (isset($razonesVistas[$clave])) {
                continue;
            }
            $razonesVistas[$clave] = true;
            PerfilProveedorRazon::create([
                'perfil_proveedor_id' => $perfilProveedorId,
                'intencion' => $intencion,
                'razon' => $codigo,
            ]);
        }

        $nombres = self::categoriasDerivadasDePares($cobertura['razones']);
        PerfilProveedorCategoria::where('perfil_proveedor_id', $perfilProveedorId)->delete();

        foreach ($nombres as $nombre) {
            $categoria = self::categoriaPorNombre($nombre);
            PerfilProveedorCategoria::create([
                'perfil_proveedor_id' => $perfilProveedorId,
                'categoria_id' => $categoria->id,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    public static function armarCaso(
        array $spec,
        Usuario $cliente,
        Usuario $proveedor,
        CategoriaServicio $categoria,
        ?Usuario $proveedorB = null,
        ?Usuario $tecnico = null,
    ): Solicitud {
        $clave = $spec['clave'];
        $existente = Solicitud::where('titulo', $clave)->first();
        if ($existente !== null) {
            return $existente;
        }

        if ($cliente->perfil_cliente_id === null || $proveedor->perfil_proveedor_id === null) {
            throw new RuntimeException("El caso «{$clave}» requiere un cliente y un proveedor con perfil.");
        }

        $estadoSolicitud = $spec['estado_solicitud'] ?? EstadoSolicitud::Abierta;
        if (is_string($estadoSolicitud)) {
            $estadoSolicitud = EstadoSolicitud::from($estadoSolicitud);
        }

        $conCotizacion = (bool) ($spec['con_cotizacion'] ?? false);
        $estadoServicio = $spec['estado_servicio'] ?? null;
        if (is_string($estadoServicio)) {
            $estadoServicio = EstadoServicio::from($estadoServicio);
        }

        $sintoma = trim((string) ($spec['sintoma'] ?? 'sin_internet'));
        if ($sintoma === '') {
            throw new RuntimeException("El caso «{$clave}» necesita síntoma.");
        }

        $ahora = Carbon::now('UTC');

        $solicitud = Solicitud::create([
            'perfil_cliente_id' => $cliente->perfil_cliente_id,
            'categoria_id' => $categoria->id,
            'dirigida_a_perfil_proveedor_id' => ! empty($spec['dirigida']) ? $proveedor->perfil_proveedor_id : null,
            'titulo' => $clave,
            'descripcion' => $spec['descripcion'] ?? 'Equipo sin red',
            'estado' => $estadoSolicitud,
            'datos_cerrados' => $estadoSolicitud !== EstadoSolicitud::Abierta || $conCotizacion,
            'clasificacion_pendiente' => (bool) ($spec['clasificacion_pendiente'] ?? false),
            'intencion' => ($spec['intencion'] ?? 'arreglar') ?: 'arreglar',
            'sintoma' => $sintoma,
            'creado_en' => $ahora,
        ]);

        $ubi = $spec['ubicacion'] ?? [
            'calle_numero' => 'Av. Revolución 1000',
            'colonia' => 'Zona Centro',
            'ciudad' => 'Tijuana',
            'estado' => 'Baja California',
            'codigo_postal' => '22000',
        ];
        $coords = $spec['coords'] ?? null;

        Ubicacion::create([
            'calle_numero' => $ubi['calle_numero'],
            'colonia' => $ubi['colonia'],
            'ciudad' => $ubi['ciudad'],
            'estado' => $ubi['estado'],
            'codigo_postal' => $ubi['codigo_postal'],
            'solicitud_id' => $solicitud->id,
            'latitud' => $coords[0] ?? null,
            'longitud' => $coords[1] ?? null,
        ]);

        $cotizaciones = [];
        if ($conCotizacion || $estadoServicio !== null) {
            $cotizaciones[] = self::crearParticipacionYCotizacion(
                solicitudId: $solicitud->id,
                perfilProveedorId: $proveedor->perfil_proveedor_id,
                aceptada: $estadoServicio !== null,
                texto: $spec['texto_cotizacion'] ?? 'Diagnóstico y reparación',
                costo: (string) ($spec['costo'] ?? '1500.00'),
                condiciones: $spec['condiciones'] ?? '24 horas en sitio',
                plazoInicioHoras: (int) ($spec['plazo_inicio_horas'] ?? 24),
                modalidad: $spec['modalidad'] ?? ModalidadServicio::EnSitio,
                ahora: $ahora,
            );
        }

        if (! empty($spec['segunda_cotizacion'])) {
            if ($proveedorB === null || $proveedorB->perfil_proveedor_id === null) {
                throw new RuntimeException('La segunda cotización requiere otro proveedor.');
            }
            $cotizaciones[] = self::crearParticipacionYCotizacion(
                solicitudId: $solicitud->id,
                perfilProveedorId: $proveedorB->perfil_proveedor_id,
                aceptada: false,
                texto: $spec['texto_cotizacion_b'] ?? 'Segunda oferta',
                costo: (string) ($spec['costo_b'] ?? '1800.00'),
                condiciones: $spec['condiciones_b'] ?? ($spec['condiciones'] ?? '24 horas en sitio'),
                plazoInicioHoras: (int) ($spec['plazo_b'] ?? 24),
                modalidad: $spec['modalidad_b'] ?? ModalidadServicio::EnSitio,
                ahora: $ahora,
            );
        }

        $servicio = null;
        if ($estadoServicio !== null) {
            if ($cotizaciones === []) {
                throw new RuntimeException('Un servicio requiere cotización.');
            }

            $servicio = Servicio::create([
                'solicitud_id' => $solicitud->id,
                'cotizacion_id' => $cotizaciones[0]->id,
                'perfil_proveedor_id' => $proveedor->perfil_proveedor_id,
                'tecnico_usuario_id' => $tecnico?->id,
                'estado' => $estadoServicio,
                'creado_en' => $ahora,
            ]);

            if (! empty($spec['con_informe'])) {
                if ($tecnico === null) {
                    throw new RuntimeException('El informe requiere un técnico.');
                }
                $tipoInforme = $spec['tipo_informe'] ?? TipoHistorial::Mantenimiento;
                if (is_string($tipoInforme)) {
                    $tipoInforme = TipoHistorial::from($tipoInforme);
                }

                HistorialServicio::create([
                    'servicio_id' => $servicio->id,
                    'tecnico_usuario_id' => $tecnico->id,
                    'descripcion' => $spec['texto_informe'] ?? 'Se restableció la red local',
                    'tipo' => $tipoInforme,
                    'detalle_pieza' => $spec['detalle_pieza'] ?? null,
                    'fecha' => $ahora,
                ]);
            }

            $calificacion = $spec['calificacion'] ?? null;
            if ($calificacion === 'auto') {
                foreach ([LadoCalificacion::Cliente, LadoCalificacion::Proveedor] as $lado) {
                    Calificacion::create([
                        'servicio_id' => $servicio->id,
                        'lado' => $lado,
                        'valor' => '4.5',
                        'comentario' => null,
                        'es_automatica' => true,
                    ]);
                }
            } elseif ($calificacion === 'manual') {
                Calificacion::create([
                    'servicio_id' => $servicio->id,
                    'lado' => LadoCalificacion::Cliente,
                    'valor' => '5.0',
                    'comentario' => $spec['comentario_calificacion'] ?? 'Quedó bien',
                    'es_automatica' => false,
                ]);
                Calificacion::create([
                    'servicio_id' => $servicio->id,
                    'lado' => LadoCalificacion::Proveedor,
                    'valor' => '4.5',
                    'comentario' => null,
                    'es_automatica' => true,
                ]);
            }
        }

        $reclamacionObj = null;
        if (isset($spec['reclamacion']) && $spec['reclamacion'] !== null) {
            if ($servicio === null) {
                throw new RuntimeException('La reclamación requiere un servicio.');
            }
            $estadoRec = $spec['reclamacion'] === 'abierta'
                ? EstadoReclamacion::Abierta
                : EstadoReclamacion::Cerrada;
            $catRec = $spec['categoria_reclamacion'] ?? CategoriaReclamacion::SinIniciar;
            if (is_string($catRec)) {
                $catRec = CategoriaReclamacion::from($catRec);
            }

            $reclamacionObj = Reclamacion::create([
                'servicio_id' => $servicio->id,
                'reclamante_usuario_id' => $cliente->id,
                'categoria' => $catRec,
                'motivo' => $spec['motivo_reclamacion'] ?? 'El trabajo no arrancó en el plazo acordado',
                'estado' => $estadoRec,
                'creada_en' => $ahora,
                'cerrada_en' => $estadoRec === EstadoReclamacion::Cerrada ? $ahora : null,
            ]);
        }

        $marcaCodigo = $spec['marca_codigo'] ?? null;
        if ($marcaCodigo !== null) {
            if ($servicio === null) {
                throw new RuntimeException('La marca del caso requiere un servicio.');
            }
            if (is_string($marcaCodigo)) {
                $marcaCodigo = CodigoMarca::from($marcaCodigo);
            }
            $marcaLado = $spec['marca_lado'] ?? 'proveedor';
            $perfilId = $marcaLado === 'proveedor'
                ? $proveedor->perfil_proveedor_id
                : $cliente->perfil_cliente_id;
            $columnaPerfil = $marcaLado === 'proveedor' ? 'perfil_proveedor_id' : 'perfil_cliente_id';

            $marcaExistente = Sancion::where('codigo', $marcaCodigo->value)
                ->where($columnaPerfil, $perfilId)
                ->first();

            if ($marcaExistente === null) {
                $reclamacionId = ! empty($spec['marca_via_reclamacion']) && $reclamacionObj !== null
                    ? $reclamacionObj->id
                    : null;
                $descripcionMarca = 'Marca originada en el expediente de Trabajos';

                Sancion::create([
                    'tipo' => TipoMarca::Advertencia,
                    'codigo' => $marcaCodigo,
                    'descripcion' => $descripcionMarca,
                    'perfil_cliente_id' => $marcaLado === 'cliente' ? $cliente->perfil_cliente_id : null,
                    'perfil_proveedor_id' => $marcaLado === 'proveedor' ? $proveedor->perfil_proveedor_id : null,
                    'servicio_id' => $servicio->id,
                    'reclamacion_id' => $reclamacionId,
                    'creada_en' => $ahora,
                ]);

                $perfil = $marcaLado === 'proveedor'
                    ? PerfilProveedor::find($proveedor->perfil_proveedor_id)
                    : PerfilCliente::find($cliente->perfil_cliente_id);
                $afectado = $marcaLado === 'proveedor' ? $proveedor : $cliente;

                if ($perfil !== null) {
                    self::aplicarEfectoMarcaEnPerfil(
                        usuario: $afectado,
                        perfil: $perfil,
                        tipo: TipoMarca::Advertencia,
                        codigo: $marcaCodigo,
                        descripcion: $descripcionMarca,
                        servicioId: $servicio->id,
                        reclamacionId: $reclamacionId,
                    );
                }
            }
        }

        return $solicitud;
    }

    private static function crearParticipacionYCotizacion(
        string $solicitudId,
        string $perfilProveedorId,
        bool $aceptada,
        string $texto,
        string $costo,
        string $condiciones,
        int $plazoInicioHoras,
        ModalidadServicio|string $modalidad,
        Carbon $ahora,
    ): Cotizacion {
        if (is_string($modalidad)) {
            $modalidad = ModalidadServicio::from($modalidad);
        }

        $participacion = Participacion::create([
            'solicitud_id' => $solicitudId,
            'perfil_proveedor_id' => $perfilProveedorId,
            'estado' => EstadoParticipacion::Cotizada,
            'aceptada_en' => $ahora,
        ]);

        return Cotizacion::create([
            'solicitud_id' => $solicitudId,
            'perfil_proveedor_id' => $perfilProveedorId,
            'participacion_id' => $participacion->id,
            'descripcion' => $texto,
            'costo_mxn' => $costo,
            'condiciones' => $condiciones,
            'plazo_inicio_horas' => $plazoInicioHoras,
            'modalidad' => $modalidad,
            'estado' => $aceptada ? EstadoCotizacion::Aceptada : EstadoCotizacion::Enviada,
            'creado_en' => $ahora,
        ]);
    }

    public static function aplicarEfectoMarcaEnPerfil(
        Usuario $usuario,
        PerfilCliente|PerfilProveedor $perfil,
        TipoMarca $tipo,
        CodigoMarca $codigo,
        string $descripcion,
        ?string $servicioId = null,
        ?string $reclamacionId = null,
    ): void {
        if ($tipo === TipoMarca::Sancion) {
            $perfil->conteo_marcas += 1;
            $perfil->advertencias_ciclo = 0;
            if ($perfil->conteo_marcas >= self::SANCIONES_PARA_BLOQUEO) {
                $perfil->bloqueado = true;
            }
            $perfil->save();

            return;
        }

        $perfil->advertencias_ciclo += 1;
        if ($perfil->advertencias_ciclo < self::ADVERTENCIAS_POR_SANCION) {
            $perfil->save();

            return;
        }

        $descAuto = self::PREFIJO_SANCION_AUTOMATICA . " Motivo de la última advertencia: {$descripcion}";
        Sancion::create([
            'tipo' => TipoMarca::Sancion,
            'codigo' => $codigo,
            'descripcion' => $descAuto,
            'perfil_cliente_id' => $usuario->perfil_cliente_id,
            'perfil_proveedor_id' => $usuario->perfil_proveedor_id,
            'servicio_id' => $servicioId,
            'reclamacion_id' => $reclamacionId,
            'creada_en' => Carbon::now('UTC'),
        ]);

        $perfil->conteo_marcas += 1;
        $perfil->advertencias_ciclo = 0;
        if ($perfil->conteo_marcas >= self::SANCIONES_PARA_BLOQUEO) {
            $perfil->bloqueado = true;
        }
        $perfil->save();
    }

    public static function porcentajeComision(float $costoMxn): string
    {
        $tramos = TarifaTramo::orderBy('costo_desde_mxn')->get();
        foreach ($tramos as $tramo) {
            $desde = (float) $tramo->costo_desde_mxn;
            $hasta = $tramo->costo_hasta_mxn !== null ? (float) $tramo->costo_hasta_mxn : null;
            if ($costoMxn < $desde) {
                continue;
            }
            if ($hasta === null || $costoMxn <= $hasta) {
                return number_format((float) $tramo->porcentaje, 2, '.', '');
            }
        }

        return '9.00';
    }
}
