<?php

namespace App\Http\Requests\Cuentas;

use App\Enums\FuncionProveedor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EditarCuentaRequest extends FormRequest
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
            'correo' => ['required', 'email'],
            'telefono' => ['required', 'string', 'regex:/^\d{10}$/'],
            'funcion' => ['nullable', Rule::enum(FuncionProveedor::class)],
            'contrasena' => ['nullable', 'string', 'min:8'],
        ];
    }
}
