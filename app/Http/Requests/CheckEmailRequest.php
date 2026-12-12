<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Comprobar si un correo ya está registrado.
 * (Antes esta validación estaba escrita dentro del controlador.)
 * El permiso se sigue revisando en el controlador con authorize().
 */
class CheckEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => 'required|email|max:255',
            'exclude_user_id' => 'nullable|integer|exists:users,id',
        ];
    }
}
