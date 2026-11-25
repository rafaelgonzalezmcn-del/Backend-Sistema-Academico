<?php

namespace App\Policies;

use App\Models\Modulo;
use App\Models\User;
use App\Support\AccesoCurso;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Los permisos se deciden con la regla única de App\Support\AccesoCurso:
 * el contenido pertenece a un curso (materia + sección).
 */
class ModuloPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user)
    {
        return true; // El controlador filtra por curso
    }

    public function view(User $user, Modulo $modulo)
    {
        return AccesoCurso::puedeVerModulo($user, $modulo);
    }

    public function create(User $user)
    {
        return AccesoCurso::esProfesor($user) || AccesoCurso::esAdmin($user);
    }

    /** Crear contenido dentro del módulo (tareas, materiales): admin o profesor del curso */
    public function gestionar(User $user, Modulo $modulo)
    {
        return AccesoCurso::puedeModificarModulo($user, $modulo);
    }

    public function update(User $user, Modulo $modulo)
    {
        return AccesoCurso::puedeModificarModulo($user, $modulo);
    }

    public function delete(User $user, Modulo $modulo)
    {
        return AccesoCurso::puedeModificarModulo($user, $modulo);
    }
}
