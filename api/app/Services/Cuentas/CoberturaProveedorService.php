<?php

namespace App\Services\Cuentas;

use App\Enums\IntencionSolicitud;
use App\Models\CategoriaServicio;
use App\Models\PerfilProveedor;
use App\Models\PerfilProveedorCategoria;
use App\Models\PerfilProveedorIntencion;
use App\Models\PerfilProveedorRazon;
use App\Services\Compartido\ClasificacionHelper;
use App\Services\Compartido\ConfianzaService;
use Illuminate\Support\Facades\DB;

class CoberturaProveedorService
{
    private const CODIGOS_PENDIENTES = ['no_seguro', 'otro'];

    public function __construct(
        private readonly ConfianzaService $confianza,
    ) {}

    public function leerCobertura(string $perfilProveedorId): array
    {
        $perfil = PerfilProveedor::find($perfilProveedorId);
        if ($perfil === null) {
            abort(404, 'Perfil proveedor no encontrado');
        }

        $intenciones = PerfilProveedorIntencion::where('perfil_proveedor_id', $perfilProveedorId)
            ->pluck('intencion')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $razonesRaw = PerfilProveedorRazon::where('perfil_proveedor_id', $perfilProveedorId)
            ->get()
            ->map(fn (PerfilProveedorRazon $r) => [$r->intencion, $r->razon])
            ->all();

        usort($razonesRaw, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $razones = array_map(function (array $par) {
            [$intencion, $codigo] = $par;

            return [
                'intencion' => $intencion,
                'codigo' => $codigo,
                'etiqueta_intencion' => ClasificacionHelper::etiquetaIntencion($intencion) ?? $intencion,
                'etiqueta_razon' => ClasificacionHelper::etiquetaRazon($intencion, $codigo) ?? $codigo,
            ];
        }, $razonesRaw);

        $categorias = $this->categoriasDelProveedor($perfilProveedorId);

        return [
            'perfil_proveedor_id' => $perfil->id,
            'nombre_comercial' => $perfil->nombre_comercial,
            'descripcion' => $perfil->descripcion,
            'intenciones' => $intenciones,
            'razones' => $razones,
            'categorias_derivadas' => $categorias,
        ];
    }

    public function editarPerfilProveedor(string $perfilProveedorId, array $datos): array
    {
        $perfil = PerfilProveedor::find($perfilProveedorId);
        if ($perfil === null) {
            abort(404, 'Perfil proveedor no encontrado');
        }

        DB::transaction(function () use ($perfil, $perfilProveedorId, $datos) {
            if (! empty($datos['nombre_comercial'])) {
                $perfil->nombre_comercial = $datos['nombre_comercial'];
            }
            if (! empty($datos['descripcion'])) {
                $perfil->descripcion = $datos['descripcion'];
            }
            $perfil->save();

            $this->guardarCobertura($perfilProveedorId, $datos['cobertura']);
        });

        return $this->leerCobertura($perfilProveedorId);
    }

    public function guardarCobertura(string $perfilProveedorId, array $cobertura): void
    {
        PerfilProveedorIntencion::where('perfil_proveedor_id', $perfilProveedorId)->delete();
        PerfilProveedorRazon::where('perfil_proveedor_id', $perfilProveedorId)->delete();

        $intencionesLimpias = [];
        foreach ($cobertura['intenciones'] ?? [] as $intencion) {
            $limpia = trim((string) $intencion);
            if ($limpia !== '' && ! in_array($limpia, $intencionesLimpias, true)) {
                $intencionesLimpias[] = $limpia;
                PerfilProveedorIntencion::create([
                    'perfil_proveedor_id' => $perfilProveedorId,
                    'intencion' => $limpia,
                ]);
            }
        }

        $vistas = [];
        foreach ($cobertura['razones'] ?? [] as $razon) {
            $intencion = trim((string) ($razon['intencion'] ?? ''));
            $codigo = trim((string) ($razon['codigo'] ?? ''));
            $clave = "{$intencion}|{$codigo}";
            if (isset($vistas[$clave])) {
                continue;
            }
            $vistas[$clave] = true;
            PerfilProveedorRazon::create([
                'perfil_proveedor_id' => $perfilProveedorId,
                'intencion' => $intencion,
                'razon' => $codigo,
            ]);
        }

        $this->sincronizarCategoriasDerivadas($perfilProveedorId);
    }

    public function sincronizarCategoriasDerivadas(string $perfilProveedorId): array
    {
        $pares = PerfilProveedorRazon::where('perfil_proveedor_id', $perfilProveedorId)
            ->get()
            ->map(fn (PerfilProveedorRazon $r) => [$r->intencion, $r->razon])
            ->all();

        $nombres = $this->categoriasDerivadasDePares($pares);

        PerfilProveedorCategoria::where('perfil_proveedor_id', $perfilProveedorId)->delete();

        foreach ($nombres as $nombre) {
            $categoria = CategoriaServicio::whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])->first();
            if ($categoria === null) {
                $categoria = CategoriaServicio::create(['nombre' => $nombre]);
            }
            PerfilProveedorCategoria::create([
                'perfil_proveedor_id' => $perfilProveedorId,
                'categoria_id' => $categoria->id,
            ]);
        }

        return $nombres;
    }

    public function categoriasDelProveedor(string $perfilProveedorId): array
    {
        return $this->confianza->categoriasDelProveedor($perfilProveedorId);
    }

    public function categoriasDerivadasDePares(array $pares): array
    {
        $nombres = [];
        $soloPendiente = true;

        foreach ($pares as [$intencion, $codigo]) {
            if (! in_array($codigo, self::CODIGOS_PENDIENTES, true)) {
                $soloPendiente = false;
            }
            $sugerida = ClasificacionHelper::categoriaSugerida($intencion, $codigo);
            if ($sugerida !== null && $sugerida !== '') {
                $nombres[mb_strtolower($sugerida)] = $sugerida;
            }
        }

        if ($nombres === [] || $soloPendiente) {
            $nombres[mb_strtolower(ClasificacionHelper::CATEGORIA_PARAGUAS)] = ClasificacionHelper::CATEGORIA_PARAGUAS;
        }

        $canon = [];
        foreach (ClasificacionHelper::CATEGORIAS_SERVICIO as $nombreCanon) {
            $canon[mb_strtolower($nombreCanon)] = $nombreCanon;
        }

        $resultado = [];
        foreach ($nombres as $key => $nombre) {
            $resultado[] = $canon[$key] ?? $nombre;
        }

        usort($resultado, fn (string $a, string $b) => strcmp(mb_strtolower($a), mb_strtolower($b)));

        return $resultado;
    }

    public static function intencionesValidas(): array
    {
        return array_map(fn (IntencionSolicitud $e) => $e->value, IntencionSolicitud::cases());
    }
}
