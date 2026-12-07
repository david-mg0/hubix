<?php

namespace App\Http\Requests\CatalogoGeo;

use Illuminate\Foundation\Http\FormRequest;

class ListarReportesAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'perfil_cliente_id' => ['nullable', 'uuid'],
            'perfil_proveedor_id' => ['nullable', 'uuid'],
            'limite' => ['nullable', 'integer', 'min:1', 'max:500'],
        ];
    }
}
