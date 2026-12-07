<?php

namespace Database\Seeders;

use App\Enums\CodigoMarca;
use App\Enums\EstadoEquipoComputo;
use App\Enums\EstadoParticipacion;
use App\Enums\EstadoServicio;
use App\Enums\EstadoSolicitud;
use App\Enums\TipoMarca;
use App\Models\CategoriaServicio;
use App\Models\Cotizacion;
use App\Models\EquipoComputo;
use App\Models\Participacion;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Reporte;
use App\Models\Sancion;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\SolicitudEquipo;
use App\Models\Usuario;
use Illuminate\Database\Seeder;

class CasosDemoSeeder extends Seeder
{
    public function run(): void
    {
        $catalogo = SeedSupport::cargarCatalogo();
        $porCorreo = Usuario::all()->keyBy('correo')->all();
        $this->seedFromCatalog($catalogo, $porCorreo);
    }

    /**
     * @param  array<string, mixed>  $catalogo
     * @param  array<string, Usuario>  $porCorreo
     */
    public function seedFromCatalog(array $catalogo, array $porCorreo): void
    {
        $categorias = CategoriaServicio::all()->keyBy('nombre')->all();
        foreach (SeedSupport::CATEGORIAS_SERVICIO as $nombre) {
            if (! isset($categorias[$nombre])) {
                $categorias[$nombre] = SeedSupport::categoriaPorNombre($nombre);
            }
        }

        $this->asegurarCasosDemo(
            cliente: $porCorreo[$catalogo['CLIENTE_CORREO']],
            proveedor: $porCorreo[$catalogo['PROVEEDOR_CORREO']],
            proveedorB: $porCorreo[$catalogo['PROVEEDOR2_CORREO']],
            tecnico: $porCorreo[$catalogo['TECNICO_CORREO']],
            categorias: $categorias,
        );

        $this->asegurarCasosExtra($catalogo, $porCorreo, $categorias);
        $this->asegurarParticipacionesExtra($catalogo, $porCorreo);
        $this->asegurarVinculosYEstados($catalogo, $porCorreo);
        $this->asegurarMarcas($catalogo, $porCorreo);
        $this->asegurarBajas($catalogo, $porCorreo);
        $this->asegurarCierres();
    }

    /**
     * @param  array<string, CategoriaServicio>  $categorias
     */
    private function asegurarCasosDemo(
        Usuario $cliente,
        Usuario $proveedor,
        Usuario $proveedorB,
        Usuario $tecnico,
        array $categorias,
    ): void {
        $playas = [
            'calle_numero' => 'Paseo Pedregal 220-B',
            'colonia' => 'Playas de Tijuana',
            'ciudad' => 'Tijuana',
            'estado' => 'Baja California',
            'codigo_postal' => '22504',
        ];
        $centro = [
            'calle_numero' => 'Av. Revolución 1480',
            'colonia' => 'Zona Centro',
            'ciudad' => 'Tijuana',
            'estado' => 'Baja California',
            'codigo_postal' => '22000',
        ];
        $rio = [
            'calle_numero' => 'Paseo de los Héroes 9350 int. 4',
            'colonia' => 'Zona Río',
            'ciudad' => 'Tijuana',
            'estado' => 'Baja California',
            'codigo_postal' => '22010',
        ];

        $specs = [
            [
                'clave' => 'La red de recepción se cae cada tarde',
                'descripcion' => 'Desde el lunes la red de la recepción pierde conexión entre las 16:00 y las 18:00. Las tres cajas se quedan sin sistema y hay que cobrar a mano. Ya se reinició el módem Telmex tres veces y el problema vuelve.',
                'estado_solicitud' => 'abierta',
                'intencion' => 'arreglar',
                'sintoma' => 'sin_internet',
                'categoria' => 'Redes',
                'ubicacion' => $playas,
                'coords' => [32.53050, -117.11730],
            ],
            [
                'clave' => 'Laptop del almacén no enciende',
                'descripcion' => 'Es una Dell Latitude 5540. El viernes hubo un corte de luz y desde entonces no da señal, ni siquiera el LED de carga. La necesitamos para el inventario del lunes.',
                'estado_solicitud' => 'abierta',
                'con_cotizacion' => true,
                'segunda_cotizacion' => true,
                'intencion' => 'arreglar',
                'sintoma' => 'no_enciende',
                'categoria' => 'Hardware',
                'ubicacion' => $playas,
                'coords' => [32.53050, -117.11730],
                'texto_cotizacion' => 'Diagnóstico en sitio y, si aplica, cambio de fuente 65 W. Incluye respaldo de disco si el equipo responde.',
                'costo' => '1850.00',
                'condiciones' => 'Visita el mismo día hábil. Refacción de fuente por separado si hace falta.',
                'texto_cotizacion_b' => 'Recojo en Playas, diagnóstico en taller y entrega en 24 h. No incluye pieza.',
                'costo_b' => '1200.00',
                'condiciones_b' => 'Recolección entre 9:00 y 13:00. Entrega al día siguiente hábil.',
            ],
            [
                'clave' => 'Formatear e instalar Windows 11 en caja 2',
                'descripcion' => 'La PC de caja 2 (HP ProDesk) está lentísima y el Punto de Venta se cierra solo. Queremos formateo, Windows 11 Pro y dejar instalado el soft de SoftRestaurant.',
                'estado_solicitud' => 'asignada',
                'con_cotizacion' => true,
                'estado_servicio' => 'en_curso',
                'intencion' => 'instalar',
                'sintoma' => 'pos',
                'categoria' => 'Software',
                'ubicacion' => $centro,
                'coords' => [32.51490, -117.03820],
                'texto_cotizacion' => 'Formateo, instalación de Windows 11 Pro, drivers, SoftRestaurant y prueba de impresión con la térmica del mostrador.',
                'costo' => '2200.00',
                'condiciones' => 'Un día en sitio. La licencia de Windows la pone el cliente.',
            ],
            [
                'clave' => 'Limpieza y respaldo del NAS de la oficina',
                'descripcion' => 'El Synology DS223 ya no deja entrar desde la red. Pedimos limpieza, revisión de discos y un respaldo en un disco externo que nosotros ponemos.',
                'estado_solicitud' => 'cerrada',
                'con_cotizacion' => true,
                'estado_servicio' => 'cerrado',
                'con_informe' => true,
                'calificacion' => 'auto',
                'intencion' => 'arreglar',
                'sintoma' => 'no_seguro',
                'categoria' => 'Soporte técnico',
                'ubicacion' => $rio,
                'coords' => [32.53010, -117.01980],
                'texto_cotizacion' => 'Revisión de volúmenes, SMART de ambos discos y respaldo completo a USB.',
                'costo' => '1600.00',
                'condiciones' => 'Media jornada en sitio. Disco externo lo aporta el cliente.',
                'texto_informe' => 'Se reparó el volumen 1 (se había desmontado tras un apagón). SMART de ambos Seagate IronWolf: saludable. Respaldo de 412 GB a disco WD 2 TB. Se dejó el NAS accesible por SMB y se explicó el apagado correcto.',
            ],
            [
                'clave' => 'Cambio de fuente en la PC de diseño',
                'descripcion' => 'La workstation de diseño (Dell OptiPlex) se apaga sola a los diez minutos. Huele a quemado por la parte de atrás. Pedimos cambio de fuente y prueba con Photoshop.',
                'estado_solicitud' => 'cerrada',
                'con_cotizacion' => true,
                'estado_servicio' => 'cerrado',
                'con_informe' => true,
                'calificacion' => 'manual',
                'intencion' => 'arreglar',
                'sintoma' => 'no_enciende',
                'categoria' => 'Hardware',
                'ubicacion' => $rio,
                'coords' => [32.53010, -117.01980],
                'texto_cotizacion' => 'Cambio de fuente 500 W 80 Plus y prueba de carga 40 minutos.',
                'costo' => '2450.00',
                'condiciones' => 'Incluye pieza. Garantía de 90 días sobre la fuente.',
                'tipo_informe' => 'cambio_de_pieza',
                'detalle_pieza' => 'Fuente EVGA 500 W 80 Plus White, P/N 100-W1-0500-KR',
                'texto_informe' => 'Se sustituyó la fuente original (capacitores hinchados). El equipo encendió a la primera. Prueba de 40 minutos con Photoshop y Chrome: temperaturas normales, no se apagó. Se dejó el empaque de la pieza por si hay garantía.',
                'comentario_calificacion' => 'Llegó a las 9:15 como quedó. Explicó el cambio y no se volvió a apagar en toda la tarde.',
            ],
            [
                'clave' => 'Instalar repetidor Wi-Fi en la bodega de Otay',
                'descripcion' => 'En la bodega de Otay no pega la red de la oficina. Queríamos un repetidor o un punto de acceso. Al final ya no se pudo ese día: había inventario y no dejaban pasar.',
                'estado_solicitud' => 'cancelada',
                'con_cotizacion' => true,
                'estado_servicio' => 'cancelado',
                'intencion' => 'instalar',
                'sintoma' => 'red',
                'categoria' => 'Redes',
                'ubicacion' => [
                    'calle_numero' => 'Blvd. Lázaro Cárdenas 1850',
                    'colonia' => 'Otay Constituyentes',
                    'ciudad' => 'Tijuana',
                    'estado' => 'Baja California',
                    'codigo_postal' => '22457',
                ],
                'coords' => [32.54760, -116.93800],
                'texto_cotizacion' => 'Suministro e instalación de Ubiquiti U6-Lite con backhaul al switch de oficina.',
                'costo' => '3100.00',
                'condiciones' => 'Incluye aparato. Cableado hasta 40 m. Cita de 3 horas.',
            ],
            [
                'clave' => 'La impresora del mostrador sigue sacando hojas en blanco',
                'descripcion' => 'Es una Brother HL-L2460DW. Cambiamos tóner y no cambió nada. El técnico confirmó visita a las 10:00 del jueves y a las 13:00 nadie había llegado. El mostrador cobra sin ticket.',
                'estado_solicitud' => 'asignada',
                'con_cotizacion' => true,
                'estado_servicio' => 'pendiente',
                'reclamacion' => 'abierta',
                'categoria_reclamacion' => 'sin_iniciar',
                'motivo_reclamacion' => 'Confirmaron visita a las 10:00 del jueves 13 de noviembre y no se presentaron. Nadie avisó. La impresora del mostrador sigue sin imprimir y estamos cobrando a mano.',
                'intencion' => 'arreglar',
                'sintoma' => 'no_seguro',
                'categoria' => 'Soporte técnico',
                'ubicacion' => $playas,
                'coords' => [32.53050, -117.11730],
                'texto_cotizacion' => 'Diagnóstico de fusor y, si aplica, cambio. Prueba de 20 páginas.',
                'costo' => '950.00',
                'condiciones' => 'Visita en la mañana. Pieza por separado si el fusor está dañado.',
            ],
            [
                'clave' => 'No se presentó el técnico el martes en Playas',
                'descripcion' => 'Habíamos quedado a las 11:00 para revisar el switch de recepción. Nadie llegó. Ese día se cayó la red otra vez a las 16:30.',
                'estado_solicitud' => 'asignada',
                'con_cotizacion' => true,
                'estado_servicio' => 'pendiente',
                'reclamacion' => 'cerrada',
                'marca_codigo' => 'servicio_sin_iniciar',
                'marca_via_reclamacion' => true,
                'categoria_reclamacion' => 'sin_iniciar',
                'motivo_reclamacion' => 'El servicio lleva cuatro días en pendiente. El técnico no se presentó el martes ni reprogramó. Pedimos que Nexora lo marque; no es la primera vez con este proveedor.',
                'intencion' => 'arreglar',
                'sintoma' => 'sin_internet',
                'categoria' => 'Redes',
                'ubicacion' => $playas,
                'coords' => [32.53050, -117.11730],
                'texto_cotizacion' => 'Revisión del switch TP-Link de 8 puertos y recableado del patch de recepción.',
                'costo' => '1400.00',
                'condiciones' => 'Cita de 2 horas. Si hay que cambiar el switch, se cotiza aparte.',
            ],
            [
                'clave' => 'Revisión de cámaras en el estacionamiento',
                'descripcion' => 'Dos cámaras del estacionamiento (Hikvision) dejaron de grabar el viernes. El técnico ya vino, las dejó funcionando, pero no ha subido el informe y no podemos cerrar.',
                'estado_solicitud' => 'asignada',
                'con_cotizacion' => true,
                'estado_servicio' => 'pendiente_historial',
                'marca_codigo' => 'informe_no_completado',
                'intencion' => 'arreglar',
                'sintoma' => 'sin_internet',
                'categoria' => 'Ciberseguridad',
                'ubicacion' => $centro,
                'coords' => [32.51490, -117.03820],
                'texto_cotizacion' => 'Revisión de NVR, regrabación de dos canales y prueba de 24 h.',
                'costo' => '1800.00',
                'condiciones' => 'Incluye realineación de las dos cámaras. No incluye cambio de DVR.',
            ],
        ];

        foreach ($specs as $spec) {
            $categoria = $categorias[$spec['categoria']] ?? $categorias['Soporte técnico'];
            SeedSupport::armarCaso(
                spec: $spec,
                cliente: $cliente,
                proveedor: $proveedor,
                categoria: $categoria,
                proveedorB: $proveedorB,
                tecnico: $tecnico,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $catalogo
     * @param  array<string, Usuario>  $porCorreo
     * @param  array<string, CategoriaServicio>  $categorias
     */
    private function asegurarCasosExtra(array $catalogo, array $porCorreo, array $categorias): void
    {
        $lugares = $catalogo['LUGARES'];

        foreach ($catalogo['CASOS_EXTRA'] as $spec) {
            $lugar = $lugares[$spec['lugar']];
            $spec['ubicacion'] = SeedSupport::parsearUbicacion($lugar['ubi']);
            $spec['coords'] = $lugar['coords'];

            $cliente = $porCorreo[$spec['cliente']];
            $proveedor = $porCorreo[$spec['proveedor']];
            $proveedorB = ! empty($spec['proveedor_b']) ? ($porCorreo[$spec['proveedor_b']] ?? null) : null;
            $tecnico = ! empty($spec['tecnico']) ? ($porCorreo[$spec['tecnico']] ?? null) : null;
            $categoria = $categorias[$spec['categoria']];

            SeedSupport::armarCaso(
                spec: $spec,
                cliente: $cliente,
                proveedor: $proveedor,
                categoria: $categoria,
                proveedorB: $proveedorB,
                tecnico: $tecnico,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $catalogo
     * @param  array<string, Usuario>  $porCorreo
     */
    private function asegurarParticipacionesExtra(array $catalogo, array $porCorreo): void
    {
        $ahora = now('UTC');

        foreach ($catalogo['PARTICIPACIONES_EXTRA'] as $item) {
            $solicitud = Solicitud::where('titulo', $item['titulo'])->first();
            $proveedor = $porCorreo[$item['proveedor']] ?? null;
            if ($solicitud === null || $proveedor === null || $proveedor->perfil_proveedor_id === null) {
                continue;
            }

            $existente = Participacion::where('solicitud_id', $solicitud->id)
                ->where('perfil_proveedor_id', $proveedor->perfil_proveedor_id)
                ->first();

            if ($existente !== null) {
                continue;
            }

            $estado = EstadoParticipacion::from($item['estado']);
            Participacion::create([
                'solicitud_id' => $solicitud->id,
                'perfil_proveedor_id' => $proveedor->perfil_proveedor_id,
                'estado' => $estado,
                'aceptada_en' => $estado !== EstadoParticipacion::Rechazada ? $ahora : null,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $catalogo
     * @param  array<string, Usuario>  $porCorreo
     */
    private function asegurarVinculosYEstados(array $catalogo, array $porCorreo): void
    {
        $pares = $catalogo['VINCULOS_DEMO'];
        foreach ($catalogo['CASOS_EXTRA'] as $caso) {
            foreach ($caso['equipos'] ?? [] as $nombreEquipo) {
                $pares[] = [$caso['cliente'], $nombreEquipo, $caso['clave']];
            }
        }

        foreach ($pares as [$correo, $nombreEquipo, $tituloSolicitud]) {
            $cliente = $porCorreo[$correo] ?? null;
            if ($cliente === null || $cliente->perfil_cliente_id === null) {
                continue;
            }

            $equipo = EquipoComputo::where('perfil_cliente_id', $cliente->perfil_cliente_id)
                ->where('nombre', $nombreEquipo)
                ->first();
            $solicitud = Solicitud::where('titulo', $tituloSolicitud)->first();

            if ($equipo === null || $solicitud === null) {
                continue;
            }

            $yaVinculado = SolicitudEquipo::where('solicitud_id', $solicitud->id)
                ->where('equipo_id', $equipo->id)
                ->exists();

            if (! $yaVinculado) {
                SolicitudEquipo::create([
                    'solicitud_id' => $solicitud->id,
                    'equipo_id' => $equipo->id,
                ]);
            }

            if (in_array($solicitud->estado, [EstadoSolicitud::Abierta, EstadoSolicitud::Asignada], true)) {
                $equipo->estado = EstadoEquipoComputo::EnMantenimiento;
                $equipo->save();
            }
        }

        foreach ($catalogo['EQUIPOS_INACTIVOS'] as [$correo, $nombreEquipo]) {
            $cliente = $porCorreo[$correo] ?? null;
            if ($cliente === null || $cliente->perfil_cliente_id === null) {
                continue;
            }

            $equipo = EquipoComputo::where('perfil_cliente_id', $cliente->perfil_cliente_id)
                ->where('nombre', $nombreEquipo)
                ->first();

            if ($equipo !== null && $equipo->estado !== EstadoEquipoComputo::EnMantenimiento) {
                $equipo->estado = EstadoEquipoComputo::Inactivo;
                $equipo->save();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $catalogo
     * @param  array<string, Usuario>  $porCorreo
     */
    private function asegurarMarcas(array $catalogo, array $porCorreo): void
    {
        $ahora = now('UTC');

        foreach ($catalogo['MARCAS_PERFIL'] as $bloque) {
            $usuario = $porCorreo[$bloque['correo']] ?? null;
            if ($usuario === null) {
                continue;
            }

            $tieneMarcas = false;
            if ($usuario->perfil_cliente_id !== null) {
                $tieneMarcas = Sancion::where('perfil_cliente_id', $usuario->perfil_cliente_id)->exists();
            } elseif ($usuario->perfil_proveedor_id !== null) {
                $tieneMarcas = Sancion::where('perfil_proveedor_id', $usuario->perfil_proveedor_id)->exists();
            }

            if ($tieneMarcas) {
                continue;
            }

            $perfil = $usuario->perfil_cliente_id !== null
                ? PerfilCliente::find($usuario->perfil_cliente_id)
                : PerfilProveedor::find($usuario->perfil_proveedor_id);

            if ($perfil === null) {
                continue;
            }

            foreach ($bloque['items'] as [$tipoStr, $codigoStr, $descripcion]) {
                $tipo = TipoMarca::from($tipoStr);
                $codigo = CodigoMarca::from($codigoStr);

                Sancion::create([
                    'tipo' => $tipo,
                    'codigo' => $codigo,
                    'descripcion' => $descripcion,
                    'perfil_cliente_id' => $usuario->perfil_cliente_id,
                    'perfil_proveedor_id' => $usuario->perfil_proveedor_id,
                    'creada_en' => $ahora,
                ]);

                SeedSupport::aplicarEfectoMarcaEnPerfil(
                    usuario: $usuario,
                    perfil: $perfil,
                    tipo: $tipo,
                    codigo: $codigo,
                    descripcion: $descripcion,
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $catalogo
     * @param  array<string, Usuario>  $porCorreo
     */
    private function asegurarBajas(array $catalogo, array $porCorreo): void
    {
        $ahora = now('UTC');

        foreach ($catalogo['BAJAS_SOLICITADAS'] as $correo) {
            $usuario = $porCorreo[$correo] ?? null;
            if ($usuario !== null && $usuario->baja_solicitada_en === null) {
                $usuario->baja_solicitada_en = $ahora;
                $usuario->save();
            }
        }
    }

    private function asegurarCierres(): void
    {
        $cerrados = Servicio::where('estado', EstadoServicio::Cerrado->value)->get();
        $ahora = now('UTC');

        foreach ($cerrados as $servicio) {
            $accion = "cierre_servicio:{$servicio->id}";
            $ya = Reporte::where('accion', $accion)
                ->where('metrica', 'comision_mxn')
                ->exists();

            if ($ya) {
                continue;
            }

            $cotizacion = Cotizacion::find($servicio->cotizacion_id);
            if ($cotizacion === null) {
                continue;
            }

            $costo = (float) $cotizacion->costo_mxn;
            $pctStr = SeedSupport::porcentajeComision($costo);
            $pct = (float) $pctStr;
            $comision = number_format(round($costo * $pct / 100, 2), 2, '.', '');
            $costoStr = number_format($costo, 2, '.', '');

            $metricas = [
                'comision_mxn' => $comision,
                'comision_pct' => $pctStr,
                'costo_mxn' => $costoStr,
                'alquiler_n_mxn' => '0.00',
                'cotizacion_id' => (string) $cotizacion->id,
            ];

            foreach ($metricas as $metrica => $valor) {
                Reporte::create([
                    'perfil_proveedor_id' => $servicio->perfil_proveedor_id,
                    'accion' => $accion,
                    'metrica' => $metrica,
                    'valor' => $valor,
                    'fecha' => $ahora,
                ]);
            }
        }
    }
}
