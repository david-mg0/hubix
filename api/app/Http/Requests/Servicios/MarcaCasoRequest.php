<?php

namespace App\Http\Requests\Servicios;

use App\Enums\CodigoMarca;
use App\Enums\TipoMarca;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarcaCasoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tipo' => ['required', 'string', Rule::in(array_map(fn ($e) => $e->value, TipoMarca::cases()))],
            'codigo' => ['required', 'string', Rule::in(array_map(fn ($e) => $e->value, CodigoMarca::cases()))],
            'descripcion' => ['required', 'string', 'min:1'],
            'perfil_afectado' => ['required', 'string', Rule::in(['cliente', 'proveedor'])],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (trim((string) $this->input('descripcion', '')) === '') {
                $validator->errors()->add('descripcion', 'La descripción es obligatoria');
            }
        });
    }
}
