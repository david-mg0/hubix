<?php

namespace App\Http\Requests\Cuentas;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmarRecuperacionRequest extends FormRequest
{
    use CuentasValidacionTrait;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'token' => $this->limpiarTexto($this->input('token')),
        ]);
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'min:1'],
            'contrasena' => ['required', 'string', 'min:8'],
        ];
    }
}
