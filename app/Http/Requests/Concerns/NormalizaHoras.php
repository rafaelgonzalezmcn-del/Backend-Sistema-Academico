<?php

namespace App\Http\Requests\Concerns;

/**
 * Horas de horarios en formato HH:MM con dos dígitos ("9:00" → "09:00",
 * "07:00:00" → "07:00") antes de validar.
 *
 * Antes las horas se comparaban como texto sin normalizar: "9:30" quedaba
 * "después" de "10:00" (porque "9" va después de "1"), así que se aceptaba
 * un horario de 10:00 a 9:30 y se rechazaba uno correcto de 9:00 a 10:00.
 */
trait NormalizaHoras
{
    public const PATRON_HORA = '/^([01]\d|2[0-3]):[0-5]\d$/';

    protected function normalizarHoras(array $campos = ['start_time', 'end_time']): void
    {
        $normalizadas = [];
        foreach ($campos as $campo) {
            $valor = $this->input($campo);
            if (is_string($valor) && preg_match('/^\s*(\d{1,2}):(\d{2})(?::\d{2})?\s*$/', $valor, $m)) {
                $normalizadas[$campo] = sprintf('%02d:%s', (int) $m[1], $m[2]);
            }
        }
        if ($normalizadas) {
            $this->merge($normalizadas);
        }
    }
}
