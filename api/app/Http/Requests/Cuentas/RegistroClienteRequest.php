<?php

namespace App\Http\Requests\Cuentas;

use App\Enums\TipoPerfilCliente;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RegistroClienteRequest extends FormRequest
{
    use CuentasValidacionTrait;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $datos = [
            'nombre' => $this->limpiarTexto($this->input('nombre')),
            'correo' => $this->normalizarCorreo($this->input('correo')),
            'telefono' => $this->soloDigitos($this->input('telefono')),
            'nombre_comercial' => $this->limpiarTexto($this->input('nombre_comercial')),
        ];

        if (is_array($this->input('ubicacion'))) {
            $u = $this->input('ubicacion');
            $datos['ubicacion'] = [
                'calle_numero' => $this->limpiarTexto($u['calle_numero'] ?? null),
                'colonia' => $this->limpiarTexto($u['colonia'] ?? null),
                'ciudad' => $this->limpiarTexto($u['ciudad'] ?? null),
                'estado' => $this->limpiarTexto($u['estado'] ?? null),
                'codigo_postal' => $this->limpiarTexto($u['codigo_postal'] ?? null),
            ];
        }

        $this->merge($datos);
    }

    public function rules(): array
    {
        return array_merge([
            'nombre' => ['required', 'string', 'min:1'],
            'correo' => ['required', 'email'],
            'contrasena' => ['required', 'string', 'min:8'],
            'telefono' => ['required', 'string', 'regex:/^\d{10}$/'],
            'tipo' => ['required', Rule::enum(TipoPerfilCliente::class)],
            'nombre_comercial' => ['nullable', 'string'],
        ], $this->reglasUbicacionOpcional());
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->input('tipo') !== TipoPerfilCliente::Persona->value && empty($this->input('nombre_comercial'))) {
                $validator->errors()->add('nombre_comercial', 'La empresa necesita nombre comercial');
            }
        });
    }
}
