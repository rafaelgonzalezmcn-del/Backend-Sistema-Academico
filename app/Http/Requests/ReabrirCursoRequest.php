<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Reabrir un curso cerrado: el motivo queda registrado.
 * (Antes esta validación estaba escrita dentro del controlador.)
 * El permiso se sigue revisando en el controlador con authorize().
 */
class ReabrirCursoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'motivo' => 'required|string|min:10|max:500',
        ];
    }

    public function messages(): array
    {
        return [
            'motivo.required' => 'Debes indicar el motivo de la reapertura',
            'motivo.min' => 'Describe el motivo con al menos 10 caracteres',
            'motivo.max' => 'El motivo no puede superar 500 caracteres',
        ];
    }
}
