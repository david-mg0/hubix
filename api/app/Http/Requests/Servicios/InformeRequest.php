<?php

namespace App\Http\Requests\Servicios;

use App\Enums\TipoHistorial;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InformeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'descripcion' => ['required', 'string', 'min:1'],
            'tipo' => ['required', 'string', Rule::in(array_map(fn ($e) => $e->value, TipoHistorial::cases()))],
            'detalle_pieza' => ['nullable', 'string'],
            'fecha' => ['nullable', 'date'],
            'fotos' => ['nullable', 'array', 'max:3'],
            'fotos.*.url' => ['required', 'string', 'min:1', 'max:2000'],
            'fotos.*.public_id' => ['nullable', 'string'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (trim((string) $this->input('descripcion', '')) === '') {
                $validator->errors()->add('descripcion', 'La descripción es obligatoria');
            }
            if ($this->input('tipo') === TipoHistorial::CambioDePieza->value) {
                if (trim((string) $this->input('detalle_pieza', '')) === '') {
                    $validator->errors()->add('detalle_pieza', 'El cambio de pieza requiere el detalle de la pieza');
                }
            }
            foreach ((array) $this->input('fotos', []) as $i => $foto) {
                if (trim((string) ($foto['url'] ?? '')) === '') {
                    $validator->errors()->add("fotos.{$i}.url", 'La foto necesita una URL');
                }
            }
        });
    }
}
