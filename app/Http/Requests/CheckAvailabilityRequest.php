<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Comprobar si un correo o identificación está disponible.
 * (Antes esta validación estaba escrita dentro del controlador.)
 * El permiso se sigue revisando en el controlador con authorize().
 */
class CheckAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'field' => 'required|in:email,identification_number',
            'value' => 'required|string|max:255',
            'exclude_user_id' => 'nullable|integer|exists:users,id',
        ];
    }
}
