<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Número de identificación: cédula ecuatoriana válida o pasaporte.
 *
 * - Si son solo dígitos, debe ser una cédula de 10 dígitos con provincia
 *   válida (01-24 o 30) y dígito verificador correcto (algoritmo módulo 10
 *   del Registro Civil).
 * - Si tiene letras, se toma como pasaporte: 5 a 20 letras o números.
 *
 * Antes se aceptaba cualquier texto, por ejemplo "abc".
 *
 * $valorActual: al editar, el número que ya tiene el usuario. Si no cambia
 * no se vuelve a validar, para no bloquear la edición de registros antiguos.
 */
class Identificacion implements ValidationRule
{
    public function __construct(private ?string $valorActual = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $valor = trim((string) $value);

        if ($this->valorActual !== null && $valor === $this->valorActual) {
            return;
        }

        if (ctype_digit($valor)) {
            if (!self::cedulaValida($valor)) {
                $fail('La cédula no es válida: deben ser 10 dígitos con el dígito verificador correcto.');
            }
            return;
        }

        if (!preg_match('/^[A-Za-z0-9]{5,20}$/', $valor)) {
            $fail('Ingrese una cédula de 10 dígitos o un pasaporte de 5 a 20 letras o números.');
        }
    }

    public static function cedulaValida(string $cedula): bool
    {
        if (strlen($cedula) !== 10 || !ctype_digit($cedula)) {
            return false;
        }

        $provincia = (int) substr($cedula, 0, 2);
        if (!(($provincia >= 1 && $provincia <= 24) || $provincia === 30)) {
            return false;
        }

        // Tercer dígito menor a 6 para personas naturales
        if ((int) $cedula[2] >= 6) {
            return false;
        }

        $suma = 0;
        for ($i = 0; $i < 9; $i++) {
            $producto = (int) $cedula[$i] * ($i % 2 === 0 ? 2 : 1);
            $suma += $producto > 9 ? $producto - 9 : $producto;
        }

        $verificador = (10 - ($suma % 10)) % 10;

        return $verificador === (int) $cedula[9];
    }
}
