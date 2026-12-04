<?php

namespace App\Http\Requests\Concerns;

/**
 * Quita etiquetas HTML de los nombres antes de validarlos.
 *
 * Antes un nombre como "<img src=x onerror=alert(1)>Ana" se guardaba tal cual.
 * Vue lo muestra como texto (no se ejecuta), pero quedaba en la base de datos
 * y podía aparecer en actas, Excel o cualquier pantalla futura que use HTML.
 * Es la misma limpieza que ya se hace en módulos y tareas (strip_tags).
 */
trait LimpiaNombres
{
    protected function limpiarNombres(array $campos = ['first_name', 'last_name']): void
    {
        $limpios = [];
        foreach ($campos as $campo) {
            $valor = $this->input($campo);
            if (is_string($valor)) {
                $limpios[$campo] = trim(strip_tags($valor));
            }
        }
        if ($limpios) {
            $this->merge($limpios);
        }
    }

    /**
     * Correo en minúsculas y sin espacios ANTES de validar.
     * Antes se pasaba a minúsculas solo al guardar: "E1@X.COM" superaba la
     * regla unique (que compara el texto tal cual) y la base de datos lo
     * rechazaba con un error 500 que mostraba la consulta SQL.
     */
    /**
     * Identificación sin guiones ni espacios y en mayúsculas ("130000000-1" → "1300000001").
     * Se hace antes de validar para que la regla de cédula y la de unique
     * comparen lo mismo que se guarda.
     */
    protected function normalizarIdentificacion(string $campo = 'identification_number'): void
    {
        $valor = $this->input($campo);
        if (is_string($valor) && $valor !== '') {
            $this->merge([$campo => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $valor))]);
        }
    }

    protected function normalizarCorreo(string $campo = 'email'): void
    {
        $valor = $this->input($campo);
        if (is_string($valor)) {
            $this->merge([$campo => strtolower(trim($valor))]);
        }
    }
}
