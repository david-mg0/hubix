<?php

namespace App\Http\Requests\Cuentas;

use App\Enums\IntencionSolicitud;
use App\Services\Compartido\ClasificacionHelper;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait CuentasValidacionTrait
{
    protected function limpiarTexto(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $limpio = trim($valor);

        return $limpio === '' ? null : $limpio;
    }

    protected function normalizarCorreo(?string $correo): ?string
    {
        if ($correo === null) {
            return null;
        }

        return mb_strtolower(trim($correo));
    }

    protected function soloDigitos(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        return preg_replace('/\D+/', '', $valor) ?? '';
    }

    protected function reglasUbicacionOpcional(): array
    {
        return [
            'ubicacion' => ['nullable', 'array'],
            'ubicacion.calle_numero' => ['required_with:ubicacion', 'string', 'min:1'],
            'ubicacion.colonia' => ['required_with:ubicacion', 'string', 'min:1'],
            'ubicacion.ciudad' => ['required_with:ubicacion', 'string', 'min:1'],
            'ubicacion.estado' => ['required_with:ubicacion', 'string', 'min:1'],
            'ubicacion.codigo_postal' => ['required_with:ubicacion', 'string', 'regex:/^\d{5}$/'],
        ];
    }

    protected function reglasCobertura(): array
    {
        $intencionesValidas = array_map(fn (IntencionSolicitud $e) => $e->value, IntencionSolicitud::cases());

        return [
            'cobertura' => ['required', 'array'],
            'cobertura.intenciones' => ['required', 'array', 'min:1'],
            'cobertura.intenciones.*' => ['required', 'string', Rule::in($intencionesValidas)],
            'cobertura.razones' => ['required', 'array', 'min:1'],
            'cobertura.razones.*' => ['required', 'array'],
            'cobertura.razones.*.intencion' => ['required', 'string', Rule::in($intencionesValidas)],
            'cobertura.razones.*.codigo' => ['required', 'string', 'min:1'],
        ];
    }

    protected function validarCoberturaCoherente(Validator $validator, string $prefijo = 'cobertura'): void
    {
        $cobertura = $this->input($prefijo);
        if (! is_array($cobertura)) {
            return;
        }

        $intenciones = array_values(array_unique(array_filter(
            array_map(fn ($i) => trim((string) $i), $cobertura['intenciones'] ?? []),
            fn ($i) => $i !== ''
        )));
        $razones = $cobertura['razones'] ?? [];
        if (! is_array($razones) || $intenciones === []) {
            return;
        }

        foreach ($razones as $idx => $razon) {
            if (! is_array($razon)) {
                continue;
            }
            $intencion = trim((string) ($razon['intencion'] ?? ''));
            $codigo = trim((string) ($razon['codigo'] ?? ''));
            if (! in_array($intencion, $intenciones, true)) {
                $validator->errors()->add(
                    "{$prefijo}.razones.{$idx}.intencion",
                    'Hay una razón de un tipo de trabajo que no marcaste'
                );
                continue;
            }
            if (! in_array($codigo, ClasificacionHelper::razonesDe($intencion), true)) {
                $validator->errors()->add(
                    "{$prefijo}.razones.{$idx}.codigo",
                    'Razón o síntoma no válido para ese tipo de trabajo'
                );
            }
        }
    }
}
