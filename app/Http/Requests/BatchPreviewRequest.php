<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Vista previa de una operación masiva sobre usuarios (máximo 200).
 * (Antes esta validación estaba escrita dentro del controlador.)
 * El permiso se sigue revisando en el controlador con authorize().
 */
class BatchPreviewRequest extends FormRequest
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
            'action' => 'required|in:assign_section,deactivate',
            'section_id' => 'nullable|integer|exists:sections,id',
        ];
    }

    public function messages(): array
    {
        return [
            'user_ids.max' => 'Máximo 200 usuarios por operación masiva',
        ];
    }
}
