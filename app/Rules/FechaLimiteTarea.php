<?php

namespace App\Rules;

use App\Models\Modulo;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * La fecha límite de una tarea no puede estar en el pasado
 * ni después del fin del año lectivo del curso.
 *
 * Antes se aceptaban fechas como 2020-01-01 (la tarea nacía vencida)
 * o 3000-01-01 (nunca vencía).
 *
 * $fechaActual: al editar, la fecha que ya tiene la tarea. Si no cambia,
 * no se vuelve a validar (así se puede editar el título de una tarea
 * que ya venció sin que el formulario la rechace).
 */
class FechaLimiteTarea implements ValidationRule
{
    public function __construct(
        private ?int $moduloId,
        private ?Carbon $fechaActual = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $fecha = Carbon::parse($value);
        } catch (\Throwable $e) {
            return; // la regla 'date' ya informa el formato inválido
        }

        // Se compara al minuto: el formulario envía "AAAA-MM-DDTHH:MM", sin segundos
        if ($this->fechaActual && $fecha->format('Y-m-d H:i') === $this->fechaActual->format('Y-m-d H:i')) {
            return;
        }

        if ($fecha->lt(now()->startOfDay())) {
            $fail('La fecha límite no puede estar en el pasado.');
            return;
        }

        $finAnio = $this->finDelAnioLectivo();
        if ($finAnio && $fecha->gt($finAnio)) {
            $fail('La fecha límite no puede ser posterior al fin del año lectivo (' . $finAnio->format('d/m/Y') . ').');
        }
    }

    private function finDelAnioLectivo(): ?Carbon
    {
        if (!$this->moduloId) {
            return null;
        }

        $fin = Modulo::with('curso.section.schoolYear')->find($this->moduloId)
            ?->curso?->section?->schoolYear?->end_date;

        return $fin ? Carbon::parse($fin)->endOfDay() : null;
    }
}
