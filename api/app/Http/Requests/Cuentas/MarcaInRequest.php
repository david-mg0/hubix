<?php

namespace App\Http\Requests\Cuentas;

use App\Enums\CodigoMarca;
use App\Enums\TipoMarca;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarcaInRequest extends FormRequest
{
    use CuentasValidacionTrait;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'descripcion' => $this->limpiarTexto($this->input('descripcion')),
        ]);
    }

    public function rules(): array
    {
        return [
            'tipo' => ['required', Rule::enum(TipoMarca::class)],
            'codigo' => ['required', Rule::enum(CodigoMarca::class)],
            'descripcion' => ['required', 'string', 'min:1'],
        ];
    }
}
