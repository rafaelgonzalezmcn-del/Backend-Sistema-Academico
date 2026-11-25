<?php

namespace App\Policies;

use App\Models\Material;
use App\Models\User;
use App\Support\AccesoCurso;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Los permisos se deciden con la regla única de App\Support\AccesoCurso:
 * el contenido pertenece a un curso (materia + sección).
 */
class MaterialPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user)
    {
        return true; // El controlador filtra por curso
    }

    public function view(User $user, Material $material)
    {
        return AccesoCurso::puedeVerModulo($user, $material->modulo);
    }

    public function create(User $user)
    {
        return AccesoCurso::esProfesor($user) || AccesoCurso::esAdmin($user);
    }

    public function update(User $user, Material $material)
    {
        return AccesoCurso::puedeModificarModulo($user, $material->modulo);
    }

    public function delete(User $user, Material $material)
    {
        return AccesoCurso::puedeModificarModulo($user, $material->modulo);
    }
}
