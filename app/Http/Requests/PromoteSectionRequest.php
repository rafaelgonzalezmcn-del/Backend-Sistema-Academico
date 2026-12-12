<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Promover a todos los estudiantes elegibles de una sección.
 * (Antes esta validación estaba escrita dentro del controlador.)
 * El permiso se sigue revisando en el controlador con authorize().
 */
class PromoteSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'target_grade_id' => 'required|integer|exists:grades,id',
            'move_type' => 'required|in:promote,repeat',
            'observations' => 'nullable|string|max:500',
        ];
    }
}
