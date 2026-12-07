<?php

namespace App\Http\Requests\CatalogoGeo;

use Illuminate\Foundation\Http\FormRequest;

class ReversaMapaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'lat' => ['required', 'numeric', 'min:-90', 'max:90'],
            'lon' => ['required', 'numeric', 'min:-180', 'max:180'],
        ];
    }
}
