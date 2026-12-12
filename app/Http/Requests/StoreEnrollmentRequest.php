<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\LimpiaNombres;
use App\Rules\Identificacion;
use App\Support\ReglasUsuario;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Matrícula: de un estudiante nuevo (se envía su nombre, correo, etc.)
 * o de uno que ya existe (se envía student_id).
 *
 * Antes esta validación estaba escrita dentro de EnrollmentController y
 * esta clase existía pero no se usaba.
 */
class StoreEnrollmentRequest extends FormRequest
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

    /** ¿Es la matrícula de un estudiante nuevo? */
    public function isNewStudent(): bool
    {
        return filled($this->input('first_name'));
    }

    public function rules(): array
    {
        if ($this->isNewStudent()) {
            return [
                'first_name' => 'required|string|max:255',
                'last_name' => 'nullable|string|max:255',
                'email' => 'required|email|max:255|unique:users,email',
                'password' => ['required', 'string', ReglasUsuario::password()],
                'identification_number' => ['nullable', 'unique:users,identification_number', new Identificacion()],
                'phone' => 'nullable|string|max:20',
                'section_id' => 'required|exists:sections,id',
            ];
        }

        return [
            'student_id' => 'required|exists:users,id',
            'section_id' => 'required|exists:sections,id',
        ];
    }

    public function messages(): array
    {
        return [
            'first_name.required' => 'El nombre del estudiante es requerido',
            'email.required' => 'El correo electrónico es requerido',
            'email.unique' => 'Ya existe un usuario con este correo',
            'password.required' => 'La contraseña es requerida',
            'identification_number.unique' => 'Ya existe un usuario con esta identificación',
            'student_id.required' => 'Debe seleccionar un estudiante',
            'student_id.exists' => 'El estudiante seleccionado no existe',
            'section_id.required' => 'Debe seleccionar una sección',
            'section_id.exists' => 'La sección seleccionada no existe',
        ];
    }
}
