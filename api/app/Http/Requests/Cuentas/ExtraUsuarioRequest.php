<?php

namespace App\Http\Requests\Cuentas;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExtraUsuarioRequest extends FormRequest
{
    use CuentasValidacionTrait;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nombre' => $this->limpiarTexto($this->input('nombre')),
            'correo' => $this->normalizarCorreo($this->input('correo')),
            'telefono' => $this->soloDigitos($this->input('telefono')),
        ]);
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'min:1'],
            'correo' => ['required', 'string', 'min:1'],
            'contrasena' => ['required', 'string', 'min:8'],
            'telefono' => ['required', 'string', 'regex:/^\d{10}$/'],
            'funcion' => ['required', 'string', Rule::in(['administrativo', 'tecnico'])],
        ];
    }
}
