<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Promover (o hacer repetir) a un estudiante.
 * (Antes esta validación estaba escrita dentro del controlador.)
 * El permiso se sigue revisando en el controlador con authorize().
 */
class PromoteStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'target_section_id' => 'required|integer|exists:sections,id',
            'move_type' => 'required|in:promote,repeat',
            'observations' => 'nullable|string|max:500',
        ];
    }
}
