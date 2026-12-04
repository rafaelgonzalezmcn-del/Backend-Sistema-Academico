<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Decide qué mensaje de error se le puede mostrar al usuario.
 *
 * Los servicios lanzan \Exception con mensajes pensados para el usuario
 * ("El profesor ya tiene una clase en ese horario..."): esos se muestran.
 * Pero en los mismos catch caían errores internos (de la base de datos, de
 * PHP) y se devolvía su texto tal cual: la consulta SQL completa, el nombre
 * de la base, el servidor, el puerto y hasta un hash de contraseña.
 * Esos se registran en el log y el usuario recibe un mensaje genérico.
 */
class MensajeError
{
    public static function seguro(Throwable $e, string $generico = 'No se pudo completar la operación. Intenta de nuevo o contacta al administrador.'): string
    {
        if (self::esInterno($e)) {
            Log::error($generico . ' | ' . get_class($e) . ': ' . $e->getMessage(), [
                'archivo' => $e->getFile() . ':' . $e->getLine(),
            ]);

            return $generico;
        }

        return $e->getMessage();
    }

    public static function esInterno(Throwable $e): bool
    {
        return $e instanceof \Illuminate\Database\QueryException
            || $e instanceof \PDOException
            || $e instanceof \ErrorException
            || $e instanceof \Error; // TypeError, ValueError, etc.
    }
}
