<?php

namespace App\Policies;

use App\Models\Parametro;
use App\Models\User;
use App\Support\AccesoCurso;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Los permisos se deciden con la regla única de App\Support\AccesoCurso:
 * el contenido pertenece a un curso (materia + sección).
 */
class ParametroPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user)
    {
        return true;
    }

    public function view(User $user, Parametro $parametro)
    {
        return AccesoCurso::puedeVerModulo($user, $parametro->parcial?->modulo);
    }

    public function create(User $user)
    {
        return AccesoCurso::esProfesor($user) || AccesoCurso::esAdmin($user);
    }

    public function update(User $user, Parametro $parametro)
    {
        return AccesoCurso::puedeModificarModulo($user, $parametro->parcial?->modulo);
    }

    public function delete(User $user, Parametro $parametro)
    {
        return AccesoCurso::puedeModificarModulo($user, $parametro->parcial?->modulo);
    }
}
