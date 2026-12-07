<?php

namespace App\Http\Requests\Cuentas;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class EditarPerfilProveedorRequest extends FormRequest
{
    use CuentasValidacionTrait;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nombre_comercial' => $this->limpiarTexto($this->input('nombre_comercial')),
            'descripcion' => $this->limpiarTexto($this->input('descripcion')),
        ]);
    }

    public function rules(): array
    {
        return array_merge([
            'nombre_comercial' => ['nullable', 'string'],
            'descripcion' => ['nullable', 'string'],
        ], $this->reglasCobertura());
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $this->validarCoberturaCoherente($validator, 'cobertura');
        });
    }
}
