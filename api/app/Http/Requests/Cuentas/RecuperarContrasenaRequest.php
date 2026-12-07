<?php

namespace App\Http\Requests\Cuentas;

use Illuminate\Foundation\Http\FormRequest;

class RecuperarContrasenaRequest extends FormRequest
{
    use CuentasValidacionTrait;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'correo' => $this->normalizarCorreo($this->input('correo')),
        ]);
    }

    public function rules(): array
    {
        return [
            'correo' => ['required', 'email'],
        ];
    }
}
