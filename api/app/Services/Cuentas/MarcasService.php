<?php

namespace App\Services\Cuentas;

use App\Enums\CodigoMarca;
use App\Enums\TipoCuenta;
use App\Enums\TipoMarca;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Sancion;
use App\Models\Usuario;
use App\Services\Compartido\AvisosService;
use Illuminate\Support\Collection;

class MarcasService
{
    public const ADVERTENCIAS_POR_SANCION = 3;
    public const SANCIONES_PARA_BLOQUEO = 3;
    public const PREFIJO_SANCION_AUTOMATICA = 'Sanción automática tras tercera advertencia del ciclo.';

    public function __construct(
        private readonly AvisosService $avisos,
    ) {}

    public function aplicarMarca(
        Usuario $usuario,
        array $datos,
        ?string $servicioId = null,
        ?string $reclamacionId = null,
    ): Sancion {
        if ($usuario->tipo_cuenta === TipoCuenta::Administrador) {
            abort(422, 'Las marcas aplican a un perfil cliente o proveedor');
        }

        $codigo = $datos['codigo'] instanceof CodigoMarca
            ? $datos['codigo']
            : CodigoMarca::from((string) $datos['codigo']);
        $tipo = $datos['tipo'] instanceof TipoMarca
            ? $datos['tipo']
            : TipoMarca::from((string) $datos['tipo']);

        if (! $codigo->aplicaA($usuario->tipo_cuenta)) {
            abort(422, "Ese código no aplica a un perfil {$usuario->tipo_cuenta->value}");
        }

        $marca = Sancion::create([
            'tipo' => $tipo->value,
            'codigo' => $codigo->value,
            'descripcion' => trim((string) $datos['descripcion']),
            'perfil_cliente_id' => $usuario->perfil_cliente_id,
            'perfil_proveedor_id' => $usuario->perfil_proveedor_id,
            'servicio_id' => $servicioId,
            'reclamacion_id' => $reclamacionId,
            'creada_en' => now(),
        ]);

        $perfil = $this->perfilLigado($usuario);

        $this->aplicarEfectoMarcaEnPerfil(
            $usuario,
            $perfil,
            [
                'tipo' => $tipo,
                'codigo' => $codigo,
                'descripcion' => trim((string) $datos['descripcion']),
            ],
            $servicioId,
            $reclamacionId,
        );

        return $marca;
    }

    public function aplicarEfectoMarcaEnPerfil(
        Usuario $usuario,
        PerfilCliente|PerfilProveedor $perfil,
        array $datos,
        ?string $servicioId = null,
        ?string $reclamacionId = null,
    ): ?Sancion {
        $tipo = $datos['tipo'] instanceof TipoMarca
            ? $datos['tipo']
            : TipoMarca::from((string) $datos['tipo']);
        $codigo = $datos['codigo'] instanceof CodigoMarca
            ? $datos['codigo']
            : CodigoMarca::from((string) $datos['codigo']);
        $descripcion = (string) $datos['descripcion'];

        if ($tipo === TipoMarca::Sancion) {
            $this->sumarSancionAlConteo($perfil);
            $this->avisarMarca($usuario, $codigo, $descripcion, $perfil);

            return null;
        }

        $perfil->advertencias_ciclo = (int) $perfil->advertencias_ciclo + 1;
        $perfil->save();

        $this->avisarMarca($usuario, $codigo, $descripcion, $perfil);

        if ((int) $perfil->advertencias_ciclo < self::ADVERTENCIAS_POR_SANCION) {
            return null;
        }

        return $this->crearSancionAutomatica(
            $usuario,
            $perfil,
            $codigo,
            $descripcion,
            $servicioId,
            $reclamacionId,
        );
    }

    public function marcasDelUsuario(Usuario $usuario): Collection
    {
        if ($usuario->perfil_cliente_id !== null) {
            $query = Sancion::where('perfil_cliente_id', $usuario->perfil_cliente_id);
        } elseif ($usuario->perfil_proveedor_id !== null) {
            $query = Sancion::where('perfil_proveedor_id', $usuario->perfil_proveedor_id);
        } else {
            return collect();
        }

        return $query->get()
            ->sortByDesc(fn (Sancion $m) => [$m->creada_en?->format('Y-m-d H:i:s.u') ?? '', $m->id])
            ->values();
    }

    public function perfilLigado(Usuario $usuario): PerfilCliente|PerfilProveedor
    {
        $perfil = $usuario->perfil_cliente_id !== null
            ? PerfilCliente::find($usuario->perfil_cliente_id)
            : PerfilProveedor::find($usuario->perfil_proveedor_id);

        if ($perfil === null) {
            abort(404, 'No existe el perfil de esa cuenta');
        }

        return $perfil;
    }

    private function sumarSancionAlConteo(PerfilCliente|PerfilProveedor $perfil): void
    {
        $perfil->conteo_marcas = (int) $perfil->conteo_marcas + 1;
        $perfil->advertencias_ciclo = 0;
        if ((int) $perfil->conteo_marcas >= self::SANCIONES_PARA_BLOQUEO) {
            $perfil->bloqueado = true;
        }
        $perfil->save();
    }

    private function crearSancionAutomatica(
        Usuario $usuario,
        PerfilCliente|PerfilProveedor $perfil,
        CodigoMarca $codigo,
        string $descripcionOriginal,
        ?string $servicioId,
        ?string $reclamacionId,
    ): Sancion {
        $descripcion = self::PREFIJO_SANCION_AUTOMATICA." Motivo de la última advertencia: {$descripcionOriginal}";
        $marca = Sancion::create([
            'tipo' => TipoMarca::Sancion->value,
            'codigo' => $codigo->value,
            'descripcion' => $descripcion,
            'perfil_cliente_id' => $usuario->perfil_cliente_id,
            'perfil_proveedor_id' => $usuario->perfil_proveedor_id,
            'servicio_id' => $servicioId,
            'reclamacion_id' => $reclamacionId,
            'creada_en' => now(),
        ]);

        $this->sumarSancionAlConteo($perfil);
        $this->avisarMarca($usuario, $codigo, $descripcion, $perfil);

        return $marca;
    }

    private function avisarMarca(
        Usuario $usuario,
        CodigoMarca $codigo,
        string $descripcion,
        PerfilCliente|PerfilProveedor $perfil,
    ): void {
        if ($usuario->perfil_cliente_id !== null) {
            $destinos = Usuario::where('perfil_cliente_id', $usuario->perfil_cliente_id)
                ->whereNull('baja_procesada_en')
                ->pluck('correo')
                ->all();
            $nombre = $usuario->nombre;
        } else {
            $destinos = Usuario::where('perfil_proveedor_id', $usuario->perfil_proveedor_id)
                ->whereNull('baja_procesada_en')
                ->pluck('correo')
                ->all();
            $nombre = $perfil->nombre_comercial ?: $usuario->nombre;
        }

        try {
            $this->avisos->avisoMarca(
                $destinos,
                $nombre,
                $codigo->etiqueta(),
                $descripcion,
                (bool) $perfil->bloqueado,
            );
        } catch (\Throwable) {
            // El acto de marca ya valió; un fallo de correo no lo revierte.
        }
    }
}
