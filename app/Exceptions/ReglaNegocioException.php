<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Una acción válida en forma pero que las reglas del colegio no permiten
 * (sección llena, borrar algo que todavía se usa, etc.).
 *
 * Antes estos casos lanzaban \Exception genérica y llegaban al usuario
 * como error 500 ("error del servidor"), aunque el sistema hacía lo correcto
 * al rechazarlos. Con esta excepción responden 409 (conflicto) y el mensaje
 * se muestra tal cual, también con APP_DEBUG=false.
 */
class ReglaNegocioException extends HttpException
{
    public function __construct(string $mensaje, int $codigo = 409)
    {
        parent::__construct($codigo, $mensaje);
    }
}
