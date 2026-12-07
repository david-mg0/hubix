<?php

namespace App\Http\Requests\Cuentas;

use App\Enums\TipoPerfilProveedor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RegistroProveedorRequest extends FormRequest
{
    use CuentasValidacionTrait;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $datos = [
            'nombre' => $this->limpiarTexto($this->input('nombre')),
            'correo' => $this->normalizarCorreo($this->input('correo')),
            'telefono' => $this->soloDigitos($this->input('telefono')),
            'nombre_comercial' => $this->limpiarTexto($this->input('nombre_comercial')),
            'descripcion' => $this->limpiarTexto($this->input('descripcion')),
            'tipo_cuenta' => $this->input('tipo_cuenta', 'empresa'),
        ];

        if (is_array($this->input('ubicacion'))) {
            $u = $this->input('ubicacion');
            $datos['ubicacion'] = [
                'calle_numero' => $this->limpiarTexto($u['calle_numero'] ?? null),
                'colonia' => $this->limpiarTexto($u['colonia'] ?? null),
                'ciudad' => $this->limpiarTexto($u['ciudad'] ?? null),
                'estado' => $this->limpiarTexto($u['estado'] ?? null),
                'codigo_postal' => $this->limpiarTexto($u['codigo_postal'] ?? null),
            ];
        }

        $this->merge($datos);
    }

    public function rules(): array
    {
        return array_merge([
            'nombre' => ['required', 'string', 'min:1'],
            'correo' => ['required', 'email'],
            'contrasena' => ['required', 'string', 'min:8'],
            'telefono' => ['required', 'string', 'regex:/^\d{10}$/'],
            'tipo' => ['required', Rule::enum(TipoPerfilProveedor::class)],
            'nombre_comercial' => ['required', 'string', 'min:1'],
            'descripcion' => ['required', 'string', 'min:1'],
            'tipo_cuenta' => ['sometimes', 'string', Rule::in(['empresa', 'negocio'])],
        ], $this->reglasCobertura(), $this->reglasUbicacionOpcional());
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $this->validarCoberturaCoherente($validator, 'cobertura');
        });
    }
}
