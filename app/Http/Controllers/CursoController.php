<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Services\ClassScheduleService;
use App\Services\CourseClosureService;
use App\Support\AccesoCurso;
use Illuminate\Http\Request;

/**
 * Operaciones sobre un curso (materia + sección).
 */
class CursoController extends Controller
{
    public function __construct(
        private ClassScheduleService $horarios,
        private CourseClosureService $cierre
    ) {}

    /**
     * Datos de un curso: materia, sección, grado, año lectivo, profesor y estado.
     * GET /cursos/{curso}
     */
    public function show(Request $request, Curso $curso)
    {
        $user = $request->user();

        if (!AccesoCurso::puedeVer($user, $curso)) {
            return $this->error('No tienes acceso a este curso', 403);
        }

        $curso->load([
            'subject:id,name',
            'section:id,name,grade_id,school_year_id',
            'section.grade:id,name',
            'section.schoolYear:id,name,active',
            'teacher:id,first_name,last_name',
        ]);

        return $this->success([
            'id' => $curso->id,
            'estado' => $curso->estado,
            'closed_at' => $curso->closed_at?->toIso8601String(),
            'materia' => ['id' => $curso->subject->id, 'name' => $curso->subject->name],
            'seccion' => ['id' => $curso->section->id, 'name' => $curso->section->name],
            'grado' => $curso->section->grade
                ? ['id' => $curso->section->grade->id, 'name' => $curso->section->grade->name]
                : null,
            'anio_lectivo' => $curso->section->schoolYear
                ? [
                    'id' => $curso->section->schoolYear->id,
                    'name' => $curso->section->schoolYear->name,
                    'active' => (bool) $curso->section->schoolYear->active,
                ]
                : null,
            'profesor' => $curso->teacher
                ? [
                    'id' => $curso->teacher->id,
                    'name' => trim($curso->teacher->first_name . ' ' . $curso->teacher->last_name),
                ]
                : null,
            // La pantalla usa esto para mostrar u ocultar los botones de edición
            'puede_gestionar' => AccesoCurso::puedeGestionar($user, $curso) && !$curso->estaCerrado(),
        ]);
    }

    /**
     * Cambiar el profesor de un curso (solo administrador).
     * PUT /cursos/{curso}/profesor   { "teacher_id": 5 }
     *
     * Reemplaza al titular y actualiza todos los horarios del curso.
     */
    public function cambiarProfesor(Request $request, Curso $curso)
    {
        $datos = $request->validate([
            'teacher_id' => 'required|integer|exists:users,id',
        ], [
            'teacher_id.required' => 'Debes indicar el nuevo profesor',
            'teacher_id.exists' => 'El profesor no existe',
        ]);

        try {
            $curso = $this->horarios->cambiarProfesorDelCurso($curso, (int) $datos['teacher_id']);
        } catch (\Exception $e) {
            // Mensajes de negocio: no es profesor, o choque de horario
            return $this->error(\App\Support\MensajeError::seguro($e, 'No se pudo cambiar el profesor del curso.'), 422);
        }

        return $this->success([
            'id' => $curso->id,
            'subject_id' => $curso->subject_id,
            'section_id' => $curso->section_id,
            'estado' => $curso->estado,
            'teacher' => $curso->teacher ? [
                'id' => $curso->teacher->id,
                'name' => trim($curso->teacher->first_name . ' ' . $curso->teacher->last_name),
            ] : null,
        ], 'Profesor del curso actualizado correctamente');
    }

    /**
     * Reabrir un curso cerrado (solo administrador).
     * POST /cursos/{curso}/reabrir   { "motivo": "..." }
     *
     * Anula las notas oficiales para que el profesor pueda corregir; al
     * cerrar de nuevo se recalculan. Las notas anuladas y el motivo quedan
     * en el registro de actividad.
     */
    public function reabrir(Request $request, Curso $curso)
    {
        $datos = $request->validate([
            'motivo' => 'required|string|min:10|max:500',
        ], [
            'motivo.required' => 'Debes indicar el motivo de la reapertura',
            'motivo.min' => 'Describe el motivo con al menos 10 caracteres',
            'motivo.max' => 'El motivo no puede superar 500 caracteres',
        ]);

        $curso = $this->cierre->reabrir($curso, $request->user(), trim(strip_tags($datos['motivo'])));

        return $this->success([
            'id' => $curso->id,
            'subject_id' => $curso->subject_id,
            'section_id' => $curso->section_id,
            'estado' => $curso->estado,
        ], 'Curso reabierto. El profesor ya puede hacer cambios; recuerda cerrarlo de nuevo.');
    }
}
