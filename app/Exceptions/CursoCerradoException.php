<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Se lanza cuando alguien con permiso intenta modificar un curso cerrado.
 *
 * Responde 409 (conflicto) con un mensaje claro, en lugar de un 403 genérico:
 * el usuario SÍ tiene permiso sobre el curso, pero el curso ya no admite
 * cambios hasta que el administrador lo reabra.
 */
class CursoCerradoException extends HttpException
{
    public function __construct(?string $mensaje = null)
    {
        parent::__construct(
            409,
            $mensaje ?? 'Este curso está cerrado y sus notas ya son oficiales. '
                . 'Para hacer cambios, el administrador debe reabrirlo.'
        );
    }
}
