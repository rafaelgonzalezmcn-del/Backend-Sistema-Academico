<?php

namespace App\Policies;

use App\Models\Tarea;
use App\Models\User;
use App\Support\AccesoCurso;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Los permisos se deciden con la regla única de App\Support\AccesoCurso:
 * el contenido pertenece a un curso (materia + sección).
 */
class TareaPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user)
    {
        return true; // El controlador filtra por módulo
    }

    public function view(User $user, Tarea $tarea)
    {
        return AccesoCurso::puedeVerModulo($user, $tarea->modulo);
    }

    public function create(User $user)
    {
        return AccesoCurso::esProfesor($user) || AccesoCurso::esAdmin($user);
    }

    public function update(User $user, Tarea $tarea)
    {
        return AccesoCurso::puedeModificarModulo($user, $tarea->modulo);
    }

    public function delete(User $user, Tarea $tarea)
    {
        return AccesoCurso::puedeModificarModulo($user, $tarea->modulo);
    }
}
