<?php

namespace App\Policies;

use App\Models\Curso;
use App\Models\User;
use App\Support\AccesoCurso;
use Illuminate\Auth\Access\Response;

/**
 * Permisos sobre un curso (materia + sección).
 *
 * Igual que las demás Policies del aula, delega en AccesoCurso, que es la
 * regla única de "quién puede ver o gestionar un curso" (hallazgo AR-6).
 *
 * Los mensajes se conservan iguales a los que daban antes los controladores.
 */
class CursoPolicy
{
    /** Ver el curso: el admin, su profesor y los estudiantes de la sección. */
    public function view(User $user, Curso $curso): Response
    {
        return AccesoCurso::puedeVer($user, $curso)
            ? Response::allow()
            : Response::deny('No tienes acceso a este curso');
    }

    /** Cerrar el curso (todo o un estudiante): el admin o el profesor titular. */
    public function cerrar(User $user, Curso $curso): Response
    {
        return AccesoCurso::puedeGestionar($user, $curso)
            ? Response::allow()
            : Response::deny('No tienes autorización para cerrar este curso');
    }

    /** Descargar el acta de calificaciones: el admin o el profesor titular. */
    public function descargarActa(User $user, Curso $curso): Response
    {
        return AccesoCurso::puedeGestionar($user, $curso)
            ? Response::allow()
            : Response::deny('No tienes permiso para descargar el acta de este curso');
    }
}
