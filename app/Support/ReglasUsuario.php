<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * Reglas comunes para los datos de usuarios.
 */
class ReglasUsuario
{
    /**
     * Contraseña: al menos 8 caracteres, con letras y números.
     * Antes bastaban 8 caracteres cualesquiera ("12345678").
     */
    public static function password(): Password
    {
        return Password::min(8)->letters()->numbers();
    }
}
