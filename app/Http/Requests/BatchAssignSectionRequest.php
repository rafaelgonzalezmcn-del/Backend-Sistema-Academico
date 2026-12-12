<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Asignar sección a varios estudiantes (máximo 200).
 * (Antes esta validación estaba escrita dentro del controlador.)
 * El permiso se sigue revisando en el controlador con authorize().
 */
class BatchAssignSectionRequest extends FormRequest
{
    /** Si son más de 200 usuarios basta con ese aviso (sin revisar cada id) */
    protected $stopOnFirstFailure = true;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_ids' => 'required|array|min:1|max:200',
            'user_ids.*' => 'integer|exists:users,id',
            'section_id' => 'required|integer|exists:sections,id',
            'force' => 'boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'user_ids.max' => 'Máximo 200 usuarios por operación masiva',
        ];
    }
}
