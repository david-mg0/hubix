<?php

namespace App\Http\Requests\Servicios;

use App\Enums\CategoriaReclamacion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AbrirReclamacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'categoria' => ['required', 'string', Rule::in(array_map(fn ($e) => $e->value, CategoriaReclamacion::cases()))],
            'motivo' => ['required', 'string', 'min:1'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (trim((string) $this->input('motivo', '')) === '') {
                $validator->errors()->add('motivo', 'El motivo es obligatorio');
            }
        });
    }
}
