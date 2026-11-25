<?php

namespace App\Support;

use App\Exceptions\CursoCerradoException;
use App\Models\Curso;
use App\Models\Modulo;
use App\Models\SchoolYear;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Regla única de acceso al aula virtual.
 *
 * Todo el contenido (módulos, materiales, tareas, parciales, parámetros,
 * entregas y notas) pertenece a un CURSO = materia + sección.
 *
 *   - Administrador: entra a cualquier curso.
 *   - Profesor: solo si es el profesor titular de ESE curso
 *     (dictar la misma materia en otra sección no da acceso).
 *   - Estudiante: solo si su sección es la del curso.
 *
 * Antes cada política repetía su propia versión de esta regla y solo
 * miraba la materia, por lo que secciones distintas compartían todo.
 */
class AccesoCurso
{
    public static function esAdmin(User $user): bool
    {
        return $user->role?->name === 'admin';
    }

    public static function esProfesor(User $user): bool
    {
        return $user->role?->name === 'profesor';
    }

    public static function esEstudiante(User $user): bool
    {
        return $user->role?->name === 'estudiante';
    }

    /** ¿Puede ver el contenido del curso? */
    public static function puedeVer(User $user, ?Curso $curso): bool
    {
        if (self::esAdmin($user)) {
            return true;
        }

        if (!$curso) {
            return false;
        }

        if (self::esProfesor($user)) {
            return (int) $curso->teacher_id === (int) $user->id;
        }

        if (self::esEstudiante($user)) {
            return $user->section_id !== null
                && (int) $user->section_id === (int) $curso->section_id;
        }

        return false;
    }

    /** ¿Puede crear, editar, borrar y calificar en el curso? (admin o su profesor) */
    public static function puedeGestionar(User $user, ?Curso $curso): bool
    {
        if (self::esAdmin($user)) {
            return true;
        }

        return self::esProfesor($user) && self::puedeVer($user, $curso);
    }

    /**
     * ¿Puede MODIFICAR el curso? (crear o editar contenido, calificar, entregar)
     *
     * Primero se exige el permiso normal; si lo tiene pero el curso está
     * cerrado, se lanza CursoCerradoException (409) para que el usuario
     * sepa por qué no puede, en vez de recibir un "no autorizado".
     * Un curso cerrado es de solo lectura para todos, incluido el
     * administrador, que primero debe reabrirlo.
     */
    public static function puedeModificar(User $user, ?Curso $curso): bool
    {
        if (!self::puedeGestionar($user, $curso)) {
            return false;
        }

        self::asegurarAbierto($curso);

        return true;
    }

    public static function puedeModificarModulo(User $user, ?Modulo $modulo): bool
    {
        if (!$modulo) {
            return false;
        }

        return self::puedeModificar($user, self::cursoDeModulo($modulo));
    }

    /** Lanza CursoCerradoException si el curso está cerrado. */
    public static function asegurarAbierto(?Curso $curso): void
    {
        if ($curso && $curso->estaCerrado()) {
            throw new CursoCerradoException();
        }
    }

    /** Curso al que pertenece un módulo (null si el módulo aún no tiene curso). */
    public static function cursoDeModulo(?Modulo $modulo): ?Curso
    {
        if (!$modulo || !$modulo->curso_id) {
            return null;
        }

        return $modulo->curso;
    }

    public static function puedeVerModulo(User $user, ?Modulo $modulo): bool
    {
        if (!$modulo) {
            return false;
        }

        return self::puedeVer($user, self::cursoDeModulo($modulo));
    }

    public static function puedeGestionarModulo(User $user, ?Modulo $modulo): bool
    {
        if (!$modulo) {
            return false;
        }

        return self::puedeGestionar($user, self::cursoDeModulo($modulo));
    }

    /**
     * Estudiantes activos del curso: los de SU sección, nada más.
     */
    public static function estudiantes(Curso $curso): Builder
    {
        return User::query()
            ->where('section_id', $curso->section_id)
            ->whereHas('role', fn ($q) => $q->where('name', 'estudiante'))
            ->where('activo', true);
    }

    /** ¿El usuario es un estudiante de la sección del curso? */
    public static function esEstudianteDelCurso(User $usuario, ?Curso $curso): bool
    {
        return $curso !== null
            && self::esEstudiante($usuario)
            && $usuario->section_id !== null
            && (int) $usuario->section_id === (int) $curso->section_id;
    }

    /**
     * Encuentra el curso que le corresponde a un usuario dentro de una materia.
     *
     * Sirve para las pantallas que todavía identifican el aula por materia:
     *   - Estudiante: el curso de su propia sección.
     *   - Profesor: el curso del que es titular. Si es titular de varios
     *     (dos paralelos), debe indicar la sección; si no la indica se usa
     *     el del año lectivo activo cuando solo hay uno.
     *   - Administrador: el de la sección indicada, o el único que exista.
     *
     * Devuelve null cuando no hay curso o no se puede saber cuál es.
     */
    public static function resolver(User $user, int $materiaId, ?int $sectionId = null): ?Curso
    {
        $consulta = Curso::where('subject_id', $materiaId);

        if (self::esEstudiante($user)) {
            if (!$user->section_id) {
                return null;
            }

            return $consulta->where('section_id', $user->section_id)->first();
        }

        if (self::esProfesor($user)) {
            $consulta->where('teacher_id', $user->id);
        } elseif (!self::esAdmin($user)) {
            return null;
        }

        if ($sectionId) {
            return $consulta->where('section_id', $sectionId)->first();
        }

        $cursos = $consulta->get();

        if ($cursos->count() <= 1) {
            return $cursos->first();
        }

        // Varios cursos: quedarse con el del año lectivo activo si es uno solo
        $anioActivo = SchoolYear::where('active', true)->value('id');

        if ($anioActivo) {
            $delAnio = Curso::whereIn('id', $cursos->pluck('id'))
                ->delAnio((int) $anioActivo)
                ->get();

            if ($delAnio->count() === 1) {
                return $delAnio->first();
            }
        }

        return null;
    }
}
