<?php

namespace App\Http\Requests\Cuentas;

use Illuminate\Foundation\Http\FormRequest;

class ConversionAutorizarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'extras_a_eliminar' => ['sometimes', 'array'],
            'extras_a_eliminar.*' => ['required', 'uuid'],
        ];
    }
}
