<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReabrirCursoRequest;
use App\Http\Requests\CambiarProfesorCursoRequest;
use App\Models\Curso;
use App\Models\User;
use App\Services\ClassScheduleService;
use App\Services\CourseClosureService;
use App\Services\CursoService;
use App\Support\AccesoCurso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Operaciones sobre un curso (materia + sección).
 *
 * Diciembre de 2026 (hallazgos AR-2 y AR-8): el estado, el cierre y el acta
 * se trabajan por curso_id. Antes estaban en SubjectController y se pedían
 * con /subjects/{materia}/sections/{sección}; esas rutas siguen funcionando
 * y ahora solo buscan el curso y llaman a los métodos de aquí.
 */
class CursoController extends Controller
{
    public function __construct(
        private ClassScheduleService $horarios,
        private CourseClosureService $cierre,
        private CursoService $cursos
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
    public function cambiarProfesor(CambiarProfesorCursoRequest $request, Curso $curso)
    {
        $datos = $request->validated();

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
    public function reabrir(ReabrirCursoRequest $request, Curso $curso)
    {
        $datos = $request->validated();

        $curso = $this->cierre->reabrir($curso, $request->user(), trim(strip_tags($datos['motivo'])));

        return $this->success([
            'id' => $curso->id,
            'subject_id' => $curso->subject_id,
            'section_id' => $curso->section_id,
            'estado' => $curso->estado,
        ], 'Curso reabierto. El profesor ya puede hacer cambios; recuerda cerrarlo de nuevo.');
    }

    /**
     * Participantes del curso: el profesor y los estudiantes de la sección.
     * GET /cursos/{curso}/participantes
     */
    public function participantes(Curso $curso)
    {
        $this->authorize('view', $curso);

        $lista = $this->cursos->participantes($curso);

        return $this->success($lista, null, [
            'total' => count($lista),
            'profesores' => count(array_filter($lista, fn ($p) => $p['rol'] === 'profesor')),
            'estudiantes' => count(array_filter($lista, fn ($p) => $p['rol'] === 'estudiante')),
        ]);
    }

    /**
     * ¿El curso está cerrado?
     * GET /cursos/{curso}/estado
     */
    public function estado(Curso $curso)
    {
        $this->authorize('view', $curso);

        return $this->success([
            'is_closed' => $curso->estaCerrado(),
            'curso_id' => $curso->id,
            'closed_at' => $curso->closed_at?->toIso8601String(),
        ]);
    }

    /**
     * Cerrar el curso para todos sus estudiantes (admin o profesor titular).
     * POST /cursos/{curso}/cerrar   { observations?, confirmar? }
     *
     * Si quedan tareas abiertas o estudiantes sin notas responde 409 con el
     * detalle, y solo cierra si se vuelve a enviar con confirmar: true.
     */
    public function cerrar(Request $request, Curso $curso)
    {
        $this->authorize('cerrar', $curso);

        if (!$curso->horarios()->exists()) {
            return $this->error('Esta materia no está asignada a la sección seleccionada', 422);
        }

        // Si el curso ya está cerrado se deja seguir para que el servicio
        // responda "ya fue cerrado"
        if (!$curso->estaCerrado() && !$request->boolean('confirmar')) {
            $advertencias = $this->cierre->advertenciasCierre($curso);
            if ($advertencias['tareas_abiertas'] || $advertencias['estudiantes_sin_notas']) {
                return $this->error(
                    'Antes de cerrar revisa lo siguiente. Si cierras igual, las notas quedarán oficiales así.',
                    409,
                    [],
                    array_merge(['requiere_confirmacion' => true], $advertencias)
                );
            }
        }

        try {
            $result = $this->cierre->closeCourseMassive(
                $curso->subject,
                $curso->section,
                $request->user(),
                $this->opcionesCierre($request)
            );

            return $this->success([
                'processed_students' => $result['processed_students'],
                'total_students' => $result['total_students'],
                'errors' => $result['errors'] ?? [],
            ], $result['message']);
        } catch (ValidationException $e) {
            // Por ejemplo: el curso ya fue cerrado
            return $this->error($e->getMessage(), 422, $e->errors());
        } catch (\Exception $e) {
            Log::error('Error al cerrar curso: ' . $e->getMessage());

            return $this->error('Error al cerrar el curso', 500);
        }
    }

    /**
     * Cerrar el curso solo para un estudiante (admin o profesor titular).
     * POST /cursos/{curso}/estudiantes/{student}/cerrar   { observations? }
     */
    public function cerrarEstudiante(Request $request, Curso $curso, User $student)
    {
        if (!$student->isStudent()) {
            return $this->error('El usuario seleccionado no es un estudiante', 422);
        }

        $this->authorize('cerrar', $curso);

        try {
            $course = $this->cierre->closeCourseForStudent(
                $student,
                $curso->subject,
                $curso->section,
                $request->user(),
                $this->opcionesCierre($request)
            );

            return $this->success([
                'student_id' => $student->id,
                'subject_id' => $curso->subject_id,
                'final_grade' => $course->final_grade,
                'status' => $course->status,
                'closed_at' => $course->closed_at,
            ], 'Curso cerrado correctamente para el estudiante');
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 422, $e->errors());
        } catch (\Exception $e) {
            Log::error('Error al cerrar curso para estudiante: ' . $e->getMessage());

            return $this->error('Error al cerrar el curso', 500);
        }
    }

    private function opcionesCierre(Request $request): array
    {
        $observations = $request->input('observations');

        return $observations ? ['observations' => $observations] : [];
    }
}
