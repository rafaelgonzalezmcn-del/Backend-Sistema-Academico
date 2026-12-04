<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\LimpiaNombres;
use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    use LimpiaNombres;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->limpiarNombres();
        $this->normalizarCorreo();
        $this->normalizarIdentificacion();
    }

    public function rules(): array
    {
        return [
            'first_name' => 'required|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => ['required', 'string', \App\Support\ReglasUsuario::password()],
            'identification_number' => ['nullable', 'unique:users,identification_number', new \App\Rules\Identificacion()],
            'phone' => 'nullable|string|max:20',
            'role_id' => 'required|integer|exists:roles,id',
            'section_id' => 'nullable|integer|exists:sections,id',
            'activo' => 'boolean'
        ];
    }

    public function messages(): array
    {
        return [
            'first_name.required' => 'El nombre es requerido',
            'email.required' => 'El correo electrónico es requerido',
            'email.email' => 'El correo electrónico debe ser válido',
            'email.unique' => 'Ya existe un usuario con este correo',
            'password.required' => 'La contraseña es requerida',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres',
            'role_id.required' => 'Debe seleccionar un rol para el usuario',
            'role_id.exists' => 'El rol seleccionado no existe',
            'role_id.integer' => 'El rol seleccionado no es válido'
        ];
    }
}
