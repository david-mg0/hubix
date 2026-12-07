<?php

namespace App\Services\Compartido;

use App\Enums\FuncionProveedor;
use App\Enums\IntencionSolicitud;
use App\Enums\RazonAsesoria;
use App\Enums\RazonInstalar;
use App\Enums\SintomaSolicitud;
use App\Enums\TipoCuenta;
use App\Models\PerfilProveedor;
use App\Models\Solicitud;
use App\Models\Usuario;
use Illuminate\Support\Facades\Log;

class AvisosService
{
    public function __construct(
        private readonly CorreoService $correo,
    ) {}

    public function avisoMarca(
        array $correos,
        string $nombrePerfil,
        string $codigo,
        string $descripcion,
        bool $bloqueado,
    ): ResultadoExterno {
        $asunto = 'Nexora — marca registrada en tu perfil';
        $bloqueo = $bloqueado
            ? 'Tu perfil quedó bloqueado al acumular tres marcas. Contacta a Nexora.'
            : 'Esta marca suma al conteo del perfil; el desbloqueo no lo pone en cero.';

        $texto = "El equipo Nexora registró una marca en el perfil «{$nombrePerfil}».\n"
            . "Causa: {$codigo}\n"
            . "Descripción: {$descripcion}\n\n"
            . "{$bloqueo}\n";
        $html = "<p>El equipo Nexora registró una marca en el perfil <strong>{$nombrePerfil}</strong>.</p>"
            . "<p>Causa: {$codigo}</p>"
            . "<p>{$descripcion}</p>"
            . "<p>{$bloqueo}</p>";

        $resultados = [];
        foreach ($correos as $c) {
            $limpio = trim((string) $c);
            if ($limpio !== '') {
                $resultados[] = $this->correo->enviar($limpio, $asunto, $texto, $html);
            }
        }

        return $this->combinar($resultados);
    }

    public function avisoDenegarSolicitud(string $correoCliente, string $tituloSolicitud, string $nombreProveedor): ResultadoExterno
    {
        return $this->correo->enviar(
            $correoCliente,
            'Nexora — un proveedor rechazó tu solicitud',
            "El proveedor «{$nombreProveedor}» rechazó la solicitud «{$tituloSolicitud}».\nLa solicitud sigue abierta para otros proveedores.\n",
            "<p>El proveedor <strong>{$nombreProveedor}</strong> rechazó la solicitud <strong>{$tituloSolicitud}</strong>.</p><p>La solicitud sigue abierta para otros proveedores.</p>",
        );
    }

    public function avisoVencimientoCotizacion(string $correoCliente, string $tituloSolicitud, string $nombreProveedor): ResultadoExterno
    {
        return $this->correo->enviar(
            $correoCliente,
            'Nexora — un proveedor no cotizó a tiempo',
            "El proveedor «{$nombreProveedor}» no cotizó a tiempo la solicitud «{$tituloSolicitud}». Esa participación venció; la solicitud sigue abierta.\n",
            "<p>El proveedor <strong>{$nombreProveedor}</strong> no cotizó a tiempo la solicitud <strong>{$tituloSolicitud}</strong>.</p><p>Esa participación venció; la solicitud sigue abierta.</p>",
        );
    }

    public function avisoSolicitudNueva(string $correoProveedor, string $tituloSolicitud, string $pedido): ResultadoExterno
    {
        return $this->correo->enviar(
            $correoProveedor,
            "Nexora — nueva solicitud: {$pedido}",
            "Hay una solicitud abierta ({$pedido}): «{$tituloSolicitud}».\nEntra al mercado de Nexora para aceptarla y cotizar.\n",
            "<p>Hay una solicitud abierta (<strong>{$pedido}</strong>): <strong>{$tituloSolicitud}</strong>.</p><p>Entra al mercado de Nexora para aceptarla y cotizar.</p>",
        );
    }

    public function avisoCotizacionEnviada(string $correoCliente, string $tituloSolicitud, string $nombreProveedor): ResultadoExterno
    {
        return $this->correo->enviar(
            $correoCliente,
            "Nexora — llegó una cotización para {$tituloSolicitud}",
            "El proveedor «{$nombreProveedor}» envió una cotización para «{$tituloSolicitud}». Entra a Nexora para compararla y elegir.\n",
            "<p>El proveedor <strong>{$nombreProveedor}</strong> envió una cotización para <strong>{$tituloSolicitud}</strong>.</p><p>Entra a Nexora para compararla y elegir.</p>",
        );
    }

    public function avisoCancelarServicio(string $correoContraparte, string $tituloSolicitud, string $quienCancela): ResultadoExterno
    {
        return $this->correo->enviar(
            $correoContraparte,
            'Nexora — servicio cancelado',
            "{$quienCancela} canceló el servicio de la solicitud «{$tituloSolicitud}».\n",
            "<p><strong>{$quienCancela}</strong> canceló el servicio de la solicitud <strong>{$tituloSolicitud}</strong>.</p>",
        );
    }

    public function avisarSolicitudNueva(Solicitud $solicitud, array $perfiles): void
    {
        $intencionEt = IntencionSolicitud::tryFrom($solicitud->intencion)?->etiqueta() ?? $solicitud->intencion;
        $razonEt = $this->etiquetaRazon($solicitud->intencion, $solicitud->sintoma) ?? ($solicitud->sintoma ?: '—');
        $pedido = "{$intencionEt} · {$razonEt}";

        foreach ($perfiles as $perfilId) {
            $correos = Usuario::where('perfil_proveedor_id', $perfilId)
                ->whereNull('baja_procesada_en')
                ->whereIn('tipo_cuenta', [TipoCuenta::Empresa->value, TipoCuenta::Negocio->value, TipoCuenta::Proveedor->value])
                ->where(function ($q) {
                    $q->whereNull('funcion')->orWhere('funcion', '!=', FuncionProveedor::Tecnico->value);
                })
                ->pluck('correo');

            foreach ($correos as $correo) {
                try {
                    $this->avisoSolicitudNueva($correo, $solicitud->titulo, $pedido);
                } catch (\Throwable $e) {
                    Log::info("aviso solicitud nueva omitido: {$e->getMessage()}");
                }
            }
        }
    }

    public function avisarCotizacion(Solicitud $solicitud, string $perfilProveedorId): void
    {
        $correo = $this->correoCliente($solicitud);
        if ($correo === null) {
            return;
        }
        $perfil = PerfilProveedor::find($perfilProveedorId);
        $this->avisoCotizacionEnviada($correo, $solicitud->titulo, $perfil?->nombre_comercial ?? 'proveedor');
    }

    public function avisarDenegar(Solicitud $solicitud, string $perfilProveedorId): void
    {
        $correo = $this->correoCliente($solicitud);
        if ($correo === null) {
            return;
        }
        $perfil = PerfilProveedor::find($perfilProveedorId);
        $this->avisoDenegarSolicitud($correo, $solicitud->titulo, $perfil?->nombre_comercial ?? 'proveedor');
    }

    public function avisarVencimiento(Solicitud $solicitud, string $perfilProveedorId): void
    {
        $correo = $this->correoCliente($solicitud);
        if ($correo === null) {
            return;
        }
        $perfil = PerfilProveedor::find($perfilProveedorId);
        $this->avisoVencimientoCotizacion($correo, $solicitud->titulo, $perfil?->nombre_comercial ?? 'proveedor');
    }

    public function avisarCancelar(Solicitud $solicitud, Usuario $actor, string $perfilProveedorId): void
    {
        $query = Usuario::where('id', '!=', $actor->id)->whereNull('baja_procesada_en');
        if ($actor->tipo_cuenta === TipoCuenta::Cliente) {
            $query->where('perfil_proveedor_id', $perfilProveedorId);
        } else {
            $query->where('perfil_cliente_id', $solicitud->perfil_cliente_id);
        }

        foreach ($query->pluck('correo') as $correo) {
            $this->avisoCancelarServicio($correo, $solicitud->titulo, $actor->nombre);
        }
    }

    private function correoCliente(Solicitud $solicitud): ?string
    {
        return Usuario::where('perfil_cliente_id', $solicitud->perfil_cliente_id)
            ->whereNull('baja_procesada_en')
            ->value('correo');
    }

    private function etiquetaRazon(string $intencion, ?string $razon): ?string
    {
        if ($razon === null || $razon === '') {
            return null;
        }

        return match ($intencion) {
            IntencionSolicitud::Instalar->value => RazonInstalar::tryFrom($razon)?->etiqueta(),
            IntencionSolicitud::Asesoria->value => RazonAsesoria::tryFrom($razon)?->etiqueta(),
            default => SintomaSolicitud::tryFrom($razon)?->etiqueta(),
        };
    }

    private function combinar(array $resultados): ResultadoExterno
    {
        if ($resultados === []) {
            return new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, 'sin destinatarios');
        }
        foreach ($resultados as $r) {
            if ($r->estado === ResultadoExterno::ESTADO_ENVIADO) {
                return new ResultadoExterno(ResultadoExterno::ESTADO_ENVIADO, 'al menos un aviso enviado');
            }
        }
        $todosOmitidos = collect($resultados)->every(fn ($r) => $r->estado === ResultadoExterno::ESTADO_OMITIDO);
        if ($todosOmitidos) {
            return new ResultadoExterno(ResultadoExterno::ESTADO_OMITIDO, $resultados[0]->detalle);
        }

        return new ResultadoExterno(ResultadoExterno::ESTADO_FALLIDO, 'falló el envío a uno o más destinatarios');
    }
}
