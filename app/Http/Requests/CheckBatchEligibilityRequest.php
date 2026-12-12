<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Revisar la elegibilidad de promoción de varios estudiantes.
 * (Antes esta validación estaba escrita dentro del controlador.)
 * El permiso se sigue revisando en el controlador con authorize().
 */
class CheckBatchEligibilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'required|integer|exists:users,id',
            'school_year_id' => 'nullable|integer|exists:school_years,id',
        ];
    }
}
