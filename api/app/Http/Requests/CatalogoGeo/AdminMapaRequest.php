<?php

namespace App\Http\Requests\CatalogoGeo;

use Illuminate\Foundation\Http\FormRequest;

class AdminMapaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'calle_numero' => ['required', 'string'],
            'colonia' => ['required', 'string'],
            'ciudad' => ['required', 'string'],
            'estado' => ['required', 'string'],
            'codigo_postal' => ['required', 'string'],
        ];
    }
}
