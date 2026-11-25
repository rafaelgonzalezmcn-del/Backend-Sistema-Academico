<?php

namespace App\Policies;

use App\Models\Modulo;
use App\Models\Parcial;
use App\Models\User;
use App\Support\AccesoCurso;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Los permisos se deciden con la regla única de App\Support\AccesoCurso:
 * el contenido pertenece a un curso (materia + sección).
 */
class ParcialPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user)
    {
        return true;
    }

    public function view(User $user, Parcial $parcial)
    {
        return AccesoCurso::puedeVerModulo($user, $parcial->modulo);
    }

    public function create(User $user)
    {
        return AccesoCurso::esProfesor($user) || AccesoCurso::esAdmin($user);
    }

    public function update(User $user, Parcial $parcial)
    {
        return AccesoCurso::puedeModificarModulo($user, $parcial->modulo);
    }

    /** Crear parciales y parámetros en el módulo: admin o profesor, con el curso abierto */
    public function modificarModulo(User $user, ?Modulo $modulo)
    {
        return AccesoCurso::puedeModificarModulo($user, $modulo);
    }

    /** Ver el resumen de notas del módulo: admin o profesor del curso (también con el curso cerrado) */
    public function gestionarModulo(User $user, ?Modulo $modulo)
    {
        return AccesoCurso::puedeGestionarModulo($user, $modulo);
    }

    /** Ver parciales y parámetros del módulo: cualquiera con acceso al curso */
    public function verModulo(User $user, ?Modulo $modulo)
    {
        return AccesoCurso::puedeVerModulo($user, $modulo);
    }

    public function delete(User $user, Parcial $parcial)
    {
        return AccesoCurso::esAdmin($user);
    }

    public function viewResumen(User $user)
    {
        return AccesoCurso::esProfesor($user) || AccesoCurso::esAdmin($user);
    }

    public function viewMisNotas(User $user)
    {
        return AccesoCurso::esEstudiante($user);
    }
}
