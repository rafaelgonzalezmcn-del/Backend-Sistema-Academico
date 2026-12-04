<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\LimpiaNombres;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    use LimpiaNombres;

    /** Se puede iniciar sesión escribiendo el correo con mayúsculas */
    protected function prepareForValidation(): void
    {
        $this->normalizarCorreo();
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => 'required|email',
            'password' => 'required'
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'El correo electrónico es requerido',
            'email.email' => 'El correo electrónico debe ser válido',
            'password.required' => 'La contraseña es requerida'
        ];
    }
}
