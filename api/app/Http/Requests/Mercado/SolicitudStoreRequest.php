<?php

namespace App\Http\Requests\Mercado;

use App\Enums\IntencionSolicitud;
use App\Services\Compartido\ClasificacionHelper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SolicitudStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'titulo' => ['required', 'string', 'min:1'],
            'descripcion' => ['required', 'string', 'min:1'],
            'categoria_id' => ['nullable', 'uuid'],
            'categoria' => ['nullable', 'string'],
            'intencion' => ['required', 'string', Rule::in(array_map(fn ($e) => $e->value, IntencionSolicitud::cases()))],
            'sintoma' => ['nullable', 'string'],
            'clasificacion_pendiente' => ['nullable', 'boolean'],
            'dirigida_a_perfil_proveedor_id' => ['nullable', 'uuid'],
            'equipo_ids' => ['nullable', 'array'],
            'equipo_ids.*' => ['uuid'],
            'fotos' => ['nullable', 'array', 'max:3'],
            'fotos.*.url' => ['required', 'string'],
            'fotos.*.public_id' => ['nullable', 'string'],
            'ubicacion' => ['required', 'array'],
            'ubicacion.calle_numero' => ['required', 'string', 'min:1'],
            'ubicacion.colonia' => ['required', 'string', 'min:1'],
            'ubicacion.ciudad' => ['required', 'string', 'min:1'],
            'ubicacion.estado' => ['required', 'string', 'min:1'],
            'ubicacion.codigo_postal' => ['required', 'string', 'min:1'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $titulo = trim((string) $this->input('titulo', ''));
            $descripcion = trim((string) $this->input('descripcion', ''));
            if ($titulo === '' || $descripcion === '') {
                $validator->errors()->add('titulo', 'El título y la descripción son obligatorios');
            }

            $intencion = (string) $this->input('intencion', '');
            $validas = ClasificacionHelper::razonesDe($intencion);
            $sintoma = trim((string) $this->input('sintoma', ''));
            if ($intencion !== '' && ($sintoma === '' || ! in_array($sintoma, $validas, true))) {
                $validator->errors()->add('sintoma', 'Elige la razón o síntoma de tu solicitud');
            }
        });
    }
}
