<?php

namespace App\Policies;

use App\Models\Entrega;
use App\Models\Tarea;
use App\Models\User;
use App\Support\AccesoCurso;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Los permisos se deciden con la regla única de App\Support\AccesoCurso:
 * el contenido pertenece a un curso (materia + sección).
 */
class EntregaPolicy
{
    use HandlesAuthorization;

    /** Ver las entregas de una tarea (el controlador decide qué mostrar a cada rol) */
    public function viewAny(User $user, Tarea $tarea)
    {
        return AccesoCurso::puedeVerModulo($user, $tarea->modulo);
    }

    public function view(User $user, Entrega $entrega)
    {
        if (AccesoCurso::esEstudiante($user)) {
            return (int) $entrega->estudiante_id === (int) $user->id;
        }

        return AccesoCurso::puedeGestionarModulo($user, $entrega->tarea?->modulo);
    }

    /** Subir una entrega: solo un estudiante de la sección del curso */
    public function create(User $user, Tarea $tarea)
    {
        if (!AccesoCurso::esEstudiante($user) || !AccesoCurso::puedeVerModulo($user, $tarea->modulo)) {
            return false;
        }

        AccesoCurso::asegurarAbierto(AccesoCurso::cursoDeModulo($tarea->modulo));

        return true;
    }

    /** Calificar: admin o el profesor del curso */
    public function update(User $user, Entrega $entrega)
    {
        return AccesoCurso::puedeModificarModulo($user, $entrega->tarea?->modulo);
    }

    public function delete(User $user, Entrega $entrega)
    {
        if (!AccesoCurso::esEstudiante($user) || (int) $entrega->estudiante_id !== (int) $user->id) {
            return false;
        }

        AccesoCurso::asegurarAbierto(AccesoCurso::cursoDeModulo($entrega->tarea?->modulo));

        return true;
    }
}
