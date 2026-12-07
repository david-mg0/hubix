<?php

namespace App\Services\Tableros;

use App\Enums\CodigoMarca;
use App\Models\Auditoria;
use App\Models\PerfilCliente;
use App\Models\PerfilProveedor;
use App\Models\Sancion;
use App\Models\Solicitud;
use App\Models\TarifaTramo;
use App\Models\Usuario;
use Carbon\CarbonInterface;
use Ramsey\Uuid\Uuid;

class AuditoriaConsultaService
{
    private const NS_VIRTUAL = '6f1b3a0e-7c2d-4e91-9a55-0c8e4d2b71aa';

    private const TIPO_MARCA = [
        'advertencia' => 'Advertencia',
        'sancion' => 'Sanción',
    ];

    public function listarAuditoria(
        ?string $accion = null,
        ?string $entidad = null,
        int $limite = 200,
        int $desde = 0,
    ): array {
        $filas = Auditoria::all();
        if ($filas->isEmpty()) {
            $eventos = $this->reconstruir();
        } else {
            $eventos = $filas->map(fn (Auditoria $fila) => $this->out($fila))->all();
        }

        if ($accion !== null && $accion !== '') {
            $eventos = array_values(array_filter($eventos, fn (array $e) => $e['accion'] === $accion));
        }
        if ($entidad !== null && $entidad !== '') {
            $eventos = array_values(array_filter($eventos, fn (array $e) => $e['entidad'] === $entidad));
        }

        usort($eventos, function (array $a, array $b) {
            $ka = [
                $a['_creado_dt'] !== null ? 1 : 0,
                $a['_creado_dt'] !== null ? $a['_creado_dt']->format('Y-m-d H:i:s.u') : '',
            ];
            $kb = [
                $b['_creado_dt'] !== null ? 1 : 0,
                $b['_creado_dt'] !== null ? $b['_creado_dt']->format('Y-m-d H:i:s.u') : '',
            ];

            return $kb <=> $ka;
        });

        $total = count($eventos);
        $inicio = max(0, $desde);
        $cantidad = max(1, min($limite, 500));
        $recorte = array_slice($eventos, $inicio, $cantidad);
        $recorte = $this->enriquecer($recorte);

        return [
            'total' => $total,
            'eventos' => $recorte,
        ];
    }

    private function out(Auditoria $fila): array
    {
        $creado = $fila->creado_en?->copy()->utc();

        return [
            'id' => $fila->id,
            'actor_usuario_id' => $fila->actor_usuario_id,
            'actor_nombre' => null,
            'actor_correo' => null,
            'actor_tipo' => null,
            'actor_funcion' => null,
            'accion' => $fila->accion,
            'entidad' => $fila->entidad,
            'entidad_id' => $fila->entidad_id,
            'entidad_nombre' => null,
            'detalle' => $fila->detalle,
            'creado_en' => $creado?->toIso8601String(),
            '_creado_dt' => $creado,
        ];
    }

    private function reconstruir(): array
    {
        $eventos = [];
        $ahora = now()->utc();

        foreach (Usuario::all() as $usuario) {
            if ($usuario->creado_en !== null) {
                $creado = $usuario->creado_en->copy()->utc();
                $eventos[] = [
                    'id' => $this->idVirtual('alta_cuenta', $usuario->id),
                    'actor_usuario_id' => null,
                    'actor_nombre' => null,
                    'actor_correo' => null,
                    'actor_tipo' => null,
                    'actor_funcion' => null,
                    'accion' => 'alta_cuenta',
                    'entidad' => 'usuario',
                    'entidad_id' => $usuario->id,
                    'entidad_nombre' => null,
                    'detalle' => "alta {$usuario->tipo_cuenta->value} {$usuario->correo}",
                    'creado_en' => $creado->toIso8601String(),
                    '_creado_dt' => $creado,
                ];
            }
            if ($usuario->baja_procesada_en !== null) {
                $baja = $usuario->baja_procesada_en->copy()->utc();
                $eventos[] = [
                    'id' => $this->idVirtual('baja_procesada', $usuario->id),
                    'actor_usuario_id' => null,
                    'actor_nombre' => null,
                    'actor_correo' => null,
                    'actor_tipo' => null,
                    'actor_funcion' => null,
                    'accion' => 'baja_procesada',
                    'entidad' => 'usuario',
                    'entidad_id' => $usuario->id,
                    'entidad_nombre' => null,
                    'detalle' => 'baja procesada',
                    'creado_en' => $baja->toIso8601String(),
                    '_creado_dt' => $baja,
                ];
            }
        }

        foreach (Sancion::all() as $marca) {
            $creada = ($marca->creada_en ?? $ahora)->copy()->utc();
            $eventos[] = [
                'id' => $this->idVirtual('marca', $marca->id),
                'actor_usuario_id' => null,
                'actor_nombre' => null,
                'actor_correo' => null,
                'actor_tipo' => null,
                'actor_funcion' => null,
                'accion' => 'marca',
                'entidad' => 'sancion',
                'entidad_id' => $marca->id,
                'entidad_nombre' => null,
                'detalle' => "{$marca->tipo->value}:{$marca->codigo->value}",
                'creado_en' => $creada->toIso8601String(),
                '_creado_dt' => $creada,
            ];
        }

        return $eventos;
    }

    private function idVirtual(string $accion, string $entidadId): string
    {
        return Uuid::uuid5(self::NS_VIRTUAL, "{$accion}:{$entidadId}")->toString();
    }

    private function texto(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        if ($valor instanceof \BackedEnum) {
            return (string) $valor->value;
        }
        $texto = trim((string) $valor);
        if ($texto !== '' && is_numeric($texto) && str_contains($texto, '.')) {
            $texto = rtrim(rtrim($texto, '0'), '.');
        }

        return $texto !== '' ? $texto : null;
    }

    private function enriquecer(array $eventos): array
    {
        if ($eventos === []) {
            return [];
        }

        $usuarios = Usuario::all()->keyBy('id');
        $clientes = PerfilCliente::all()->keyBy('id');
        $proveedores = PerfilProveedor::all()->keyBy('id');
        $sanciones = Sancion::all()->keyBy('id');
        $solicitudes = Solicitud::all()->keyBy('id');
        $tramos = TarifaTramo::all()->keyBy('id');

        $usuarioCliente = [];
        foreach ($usuarios as $usuario) {
            if ($usuario->perfil_cliente_id !== null && ! isset($usuarioCliente[$usuario->perfil_cliente_id])) {
                $usuarioCliente[$usuario->perfil_cliente_id] = $usuario;
            }
        }

        $resultado = [];
        foreach ($eventos as $evento) {
            unset($evento['_creado_dt']);

            $actor = $evento['actor_usuario_id'] ? $usuarios->get($evento['actor_usuario_id']) : null;
            if ($actor !== null) {
                $evento['actor_nombre'] = $actor->nombre;
                $evento['actor_correo'] = $actor->correo;
                $evento['actor_tipo'] = $this->texto($actor->tipo_cuenta);
                $evento['actor_funcion'] = $this->texto($actor->funcion);
            }

            $evento['entidad_nombre'] = $this->nombreEntidad(
                $evento['entidad'],
                $evento['entidad_id'],
                $usuarios,
                $usuarioCliente,
                $clientes,
                $proveedores,
                $sanciones,
                $solicitudes,
                $tramos,
            );

            $resultado[] = $evento;
        }

        return $resultado;
    }

    private function nombreEntidad(
        string $entidad,
        ?string $entidadId,
        $usuarios,
        array $usuarioCliente,
        $clientes,
        $proveedores,
        $sanciones,
        $solicitudes,
        $tramos,
    ): ?string {
        if ($entidadId === null) {
            return null;
        }

        if ($entidad === 'usuario') {
            $usuario = $usuarios->get($entidadId);

            return $usuario?->nombre;
        }

        if ($entidad === 'perfil_cliente') {
            $perfil = $clientes->get($entidadId);
            if ($perfil === null) {
                return null;
            }
            if ($perfil->nombre_comercial) {
                return $perfil->nombre_comercial;
            }
            $dueno = $usuarioCliente[$entidadId] ?? null;

            return $dueno !== null ? $dueno->nombre : 'Persona';
        }

        if ($entidad === 'perfil_proveedor') {
            $perfil = $proveedores->get($entidadId);

            return $perfil?->nombre_comercial;
        }

        if ($entidad === 'sancion') {
            $marca = $sanciones->get($entidadId);

            return $marca !== null ? $this->nombreMarca($marca) : null;
        }

        if ($entidad === 'solicitud') {
            $solicitud = $solicitudes->get($entidadId);

            return $solicitud?->titulo;
        }

        if ($entidad === 'tarifa_tramo') {
            $tramo = $tramos->get($entidadId);
            if ($tramo === null) {
                return null;
            }
            $hasta = $this->texto($tramo->costo_hasta_mxn);
            $desde = $this->texto($tramo->costo_desde_mxn);
            $pct = $this->texto($tramo->porcentaje);
            $rango = $hasta !== null ? "De {$desde} a {$hasta} MXN" : "Desde {$desde} MXN";

            return "{$rango} · {$pct}%";
        }

        return null;
    }

    private function nombreMarca(Sancion $marca): string
    {
        $tipo = self::TIPO_MARCA[$this->texto($marca->tipo) ?? ''] ?? 'Marca';
        $codigo = $this->texto($marca->codigo) ?? '';
        $enum = CodigoMarca::tryFrom($codigo);
        $etiqueta = $enum !== null
            ? $enum->etiqueta()
            : ucfirst(str_replace('_', ' ', $codigo));

        return "{$tipo} · {$etiqueta}";
    }
}
