<?php

namespace App\Http\Requests\Mercado;

use App\Enums\ModalidadServicio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CotizacionStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'descripcion' => ['required', 'string', 'min:1'],
            'costo_mxn' => ['required', 'numeric', 'gt:0'],
            'condiciones' => ['required', 'string', 'min:1'],
            'plazo_inicio_horas' => ['nullable', 'integer', 'in:24,48,72'],
            'modalidad' => ['nullable', 'string', Rule::in(array_map(fn ($e) => $e->value, ModalidadServicio::cases()))],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (trim((string) $this->input('descripcion', '')) === '' || trim((string) $this->input('condiciones', '')) === '') {
                $validator->errors()->add('descripcion', 'La descripción y las condiciones son obligatorias');
            }
        });
    }
}
