<?php

namespace App\Services\Servicios;

use App\Enums\CategoriaReclamacion;
use App\Enums\CodigoMarca;
use App\Enums\EstadoReclamacion;
use App\Enums\FuncionProveedor;
use App\Enums\TipoCuenta;
use App\Enums\TipoMarca;
use App\Models\Reclamacion;
use App\Models\Servicio;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Services\Compartido\PerfilesHelper;
use App\Services\Cuentas\MarcasService;

class ReclamacionesService
{
    public function __construct(
        private readonly MarcasService $marcas,
    ) {}

    public function ladoDelReclamante(Usuario $usuario): string
    {
        return $usuario->perfil_cliente_id !== null ? 'cliente' : 'proveedor';
    }

    public function reclamacionAOut(Reclamacion $item, ?Usuario $reclamante): array
    {
        $categoria = $item->categoria instanceof CategoriaReclamacion
            ? $item->categoria
            : CategoriaReclamacion::from((string) $item->categoria);
        $estado = $item->estado instanceof EstadoReclamacion
            ? $item->estado
            : EstadoReclamacion::from((string) $item->estado);

        return [
            'id' => $item->id,
            'servicio_id' => $item->servicio_id,
            'reclamante_usuario_id' => $item->reclamante_usuario_id,
            'reclamante' => $reclamante?->nombre,
            'lado' => $reclamante ? $this->ladoDelReclamante($reclamante) : 'cliente',
            'categoria' => $categoria->value,
            'categoria_etiqueta' => $categoria->etiqueta(),
            'motivo' => $item->motivo,
            'estado' => $estado->value,
            'creada_en' => $item->creada_en?->toJSON(),
            'cerrada_en' => $item->cerrada_en?->toJSON(),
        ];
    }

    public function abrirReclamacion(
        Usuario $actor,
        string $servicioId,
        ?string $categoria,
        ?string $motivo,
    ): Reclamacion {
        $servicio = Servicio::find($servicioId);
        if ($servicio === null) {
            abort(404, 'No existe ese servicio');
        }

        $solicitud = Solicitud::find($servicio->solicitud_id);
        if ($solicitud === null) {
            abort(404, 'No existe la solicitud del servicio');
        }

        if ($actor->tipo_cuenta === TipoCuenta::Administrador) {
            abort(403, 'El administrador no abre reclamaciones de oficio');
        }

        if (! $this->puedeAbrir($actor, $servicio, $solicitud)) {
            abort(403, 'Solo el cliente o un administrativo del proveedor de este servicio pueden abrir la reclamación');
        }

        $catEnum = $categoria !== null ? CategoriaReclamacion::tryFrom($categoria) : null;
        if ($catEnum === null) {
            abort(422, 'La categoría es obligatoria');
        }

        $texto = trim((string) ($motivo ?? ''));
        if ($texto === '') {
            abort(422, 'El motivo es obligatorio');
        }

        return Reclamacion::create([
            'servicio_id' => $servicio->id,
            'reclamante_usuario_id' => $actor->id,
            'categoria' => $catEnum->value,
            'motivo' => $texto,
            'estado' => EstadoReclamacion::Abierta->value,
            'creada_en' => now(),
        ]);
    }

    public function cerrarReclamacion(Reclamacion $reclamacion, array $datos): Reclamacion
    {
        if ($reclamacion->estado === EstadoReclamacion::Cerrada) {
            abort(409, 'La reclamación ya está cerrada y no se reabre');
        }

        $desenlace = (string) ($datos['desenlace'] ?? '');
        if (! in_array($desenlace, ['sin_marca', 'con_marca'], true)) {
            abort(422, 'El desenlace debe ser sin_marca o con_marca');
        }

        if ($desenlace === 'con_marca') {
            $tipoRaw = $datos['tipo'] ?? null;
            $codigoRaw = $datos['codigo'] ?? null;
            $descripcion = trim((string) ($datos['descripcion'] ?? ''));
            $perfilAfectado = $datos['perfil_afectado'] ?? null;

            $tipo = $tipoRaw instanceof TipoMarca ? $tipoRaw : ($tipoRaw !== null ? TipoMarca::tryFrom((string) $tipoRaw) : null);
            $codigo = $codigoRaw instanceof CodigoMarca ? $codigoRaw : ($codigoRaw !== null ? CodigoMarca::tryFrom((string) $codigoRaw) : null);

            if (
                $tipo === null
                || $codigo === null
                || $descripcion === ''
                || ! in_array($perfilAfectado, ['cliente', 'proveedor'], true)
            ) {
                abort(422, 'Con marca hay que indicar tipo, código, descripción y perfil afectado');
            }

            $afectado = $this->usuarioPerfilDelServicio($reclamacion->servicio_id, $perfilAfectado);

            $this->marcas->aplicarMarca(
                $afectado,
                [
                    'tipo' => $tipo,
                    'codigo' => $codigo,
                    'descripcion' => $descripcion,
                ],
                $reclamacion->servicio_id,
                $reclamacion->id,
            );
        }

        $reclamacion->estado = EstadoReclamacion::Cerrada->value;
        $reclamacion->cerrada_en = now();
        $reclamacion->save();

        return $reclamacion;
    }

    private function puedeAbrir(Usuario $actor, Servicio $servicio, Solicitud $solicitud): bool
    {
        if ($actor->tipo_cuenta === TipoCuenta::Cliente) {
            return $actor->perfil_cliente_id === $solicitud->perfil_cliente_id;
        }

        if (PerfilesHelper::esProveedor($actor) && PerfilesHelper::esLadoAdministrativo($actor)) {
            return $actor->perfil_proveedor_id === $servicio->perfil_proveedor_id;
        }

        return false;
    }

    private function usuarioPerfilDelServicio(string $servicioId, string $lado): Usuario
    {
        $servicio = Servicio::find($servicioId);
        if ($servicio === null) {
            abort(404, 'No existe ese servicio');
        }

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
