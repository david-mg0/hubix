<?php

namespace App\Http\Requests\Tableros;

use Illuminate\Foundation\Http\FormRequest;

class ListarAuditoriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'accion' => ['nullable', 'string'],
            'entidad' => ['nullable', 'string'],
            'limite' => ['nullable', 'integer'],
            'desde' => ['nullable', 'integer'],
        ];
    }
}
