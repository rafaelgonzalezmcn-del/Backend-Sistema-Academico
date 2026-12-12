<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Nuevo profesor titular de un curso.
 * (Antes esta validación estaba escrita dentro del controlador.)
 * El permiso se sigue revisando en el controlador con authorize().
 */
class CambiarProfesorCursoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'teacher_id' => 'required|integer|exists:users,id',
        ];
    }

    public function messages(): array
    {
        return [
            'teacher_id.required' => 'Debes indicar el nuevo profesor',
            'teacher_id.exists' => 'El profesor no existe',
        ];
    }
}
