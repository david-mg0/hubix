<?php

namespace App\Http\Requests\CatalogoGeo;

use Illuminate\Foundation\Http\FormRequest;

class SubirArchivoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'archivo' => ['required', 'file'],
        ];
    }
}
