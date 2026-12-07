<?php

namespace App\Http\Requests\Mercado;

use App\Enums\TipoEquipoComputo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EquipoStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'min:1', 'max:120'],
            'tipo' => ['nullable', 'string', Rule::in(array_map(fn ($e) => $e->value, TipoEquipoComputo::cases()))],
            'marca' => ['nullable', 'string', 'max:80'],
            'modelo' => ['nullable', 'string', 'max:80'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (trim((string) $this->input('nombre', '')) === '') {
                $validator->errors()->add('nombre', 'El nombre del equipo es obligatorio');
            }
        });
    }
}
