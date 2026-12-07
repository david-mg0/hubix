<?php

namespace App\Http\Requests\Servicios;

use App\Enums\CodigoMarca;
use App\Enums\TipoMarca;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CerrarReclamacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'desenlace' => ['required', 'string', Rule::in(['sin_marca', 'con_marca'])],
            'tipo' => ['nullable', 'string', Rule::in(array_map(fn ($e) => $e->value, TipoMarca::cases()))],
            'codigo' => ['nullable', 'string', Rule::in(array_map(fn ($e) => $e->value, CodigoMarca::cases()))],
            'descripcion' => ['nullable', 'string'],
            'perfil_afectado' => ['nullable', 'string', Rule::in(['cliente', 'proveedor'])],
        ];
    }
}
