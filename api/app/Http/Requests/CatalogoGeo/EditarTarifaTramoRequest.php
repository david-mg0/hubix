<?php

namespace App\Http\Requests\CatalogoGeo;

use Illuminate\Foundation\Http\FormRequest;

class EditarTarifaTramoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'uuid'],
            'porcentaje' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }
}
