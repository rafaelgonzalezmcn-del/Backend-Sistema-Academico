<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaHoras;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClassScheduleRequest extends FormRequest
{
    use NormalizaHoras;

    protected function prepareForValidation(): void
    {
        $this->normalizarHoras();
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $validDays = config('schedules.valid_days', ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo']);
        
        return [
            'teacher_id' => 'required|exists:users,id',
            'subject_id' => 'required|exists:subjects,id',
            'section_id' => 'required|exists:sections,id',
            'day' => ['required', 'string', Rule::in($validDays)],
            'start_time' => ['required', 'regex:' . self::PATRON_HORA],
            'end_time' => ['required', 'regex:' . self::PATRON_HORA, 'after:start_time'],
            // school_year_id fue eliminado - se deriva automáticamente desde section
        ];
    }

    public function messages(): array
    {
        return [
            'teacher_id.required' => 'El profesor es requerido',
            'teacher_id.exists' => 'El profesor no existe',
            'subject_id.required' => 'La materia es requerida',
            'subject_id.exists' => 'La materia no existe',
            'section_id.required' => 'La sección es requerida',
            'section_id.exists' => 'La sección no existe',
            'day.required' => 'El día es requerido',
            'day.in' => 'El día no es válido',
            'start_time.required' => 'La hora de inicio es requerida',
            'end_time.required' => 'La hora de fin es requerida',
            'start_time.regex' => 'La hora de inicio debe tener el formato HH:MM (por ejemplo 07:30)',
            'end_time.regex' => 'La hora de fin debe tener el formato HH:MM (por ejemplo 08:15)',
            'end_time.after' => 'La hora de fin debe ser posterior a la hora de inicio',
        ];
    }
}
