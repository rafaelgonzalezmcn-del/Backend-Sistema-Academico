<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Formato del acta de calificaciones (PDF o Excel).
 * (Antes esta validación estaba escrita dentro del controlador.)
 * El permiso se sigue revisando en el controlador con authorize().
 */
class DescargarActaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'formato' => 'nullable|in:pdf,xlsx',
        ];
    }

    public function messages(): array
    {
        return [
            'formato.in' => 'El formato debe ser pdf o xlsx',
        ];
    }
}
