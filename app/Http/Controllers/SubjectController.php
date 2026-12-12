<?php

namespace App\Http\Controllers;

use App\Models\Subject;
use App\Models\Section;
use App\Models\User;
use App\Models\StudentCourse;
use App\Http\Requests\StoreSubjectRequest;
use App\Http\Requests\UpdateSubjectRequest;
use App\Http\Resources\SubjectResource;
use App\Services\SubjectService;
use App\Services\CourseClosureService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SubjectController extends Controller
{
    const CACHE_TTL = 600; // 10 minutos

    public function __construct(
        private SubjectService $subjectService,
        private CourseClosureService $courseClosureService
    ) {}

    /**
     * GET /subjects
     * Listar todas las materias
     */
    public function index(Request $request)
    {
        if ($request->has('count_only')) {
            return $this->success(['total' => Subject::count()]);
        }

        $cacheKey = 'cache:subjects:all';
        
        $subjects = Cache::remember($cacheKey, self::CACHE_TTL, function () {
            return Subject::all();
        });
        
        $subjectsData = SubjectResource::collection($subjects)->resolve();
        
        return $this->success($subjectsData);
    }

    /**
     * POST /subjects
     * Crear materia (solo admin)
     */
    public function store(StoreSubjectRequest $request)
    {
        $this->authorize('create', Subject::class);
        
        $subject = $this->subjectService->create($request->validated());

        return $this->created(new SubjectResource($subject), 'Materia creada correctamente');
    }

    /**
     * GET /subjects/{subject}
     * Ver materia específica
     */
    public function show(Subject $subject)
    {
        $this->authorize('view', $subject);
        
        $user = request()->user();
        
        // Si es estudiante, agregar info de sección
        if ($user->role?->name === 'estudiante') {
            $data = $this->subjectService->getSubjectForStudent($subject, $user);
            // Estandarizado: envolver en data
            return $this->success($data);
        }
        
        // Para otros roles, usamos el Resource
        return $this->success(new SubjectResource($subject));
    }

    /**
     * PUT /subjects/{subject}
     * Actualizar materia (solo admin)
     */
    public function update(UpdateSubjectRequest $request, Subject $subject)
    {
        $this->authorize('update', $subject);
        
        $subject = $this->subjectService->update($subject, $request->validated());

        return $this->success(new SubjectResource($subject), 'Materia actualizada correctamente');
    }

    /**
     * DELETE /subjects/{subject}
     * Eliminar materia (solo admin)
     */
    public function destroy(Subject $subject)
    {
        $this->authorize('delete', $subject);
        
        $this->subjectService->delete($subject);

        return $this->success(null, 'Materia eliminada correctamente');
    }

    /**
     * GET /my-subjects
     * Obtener materias del profesor autenticado
     */
    public function mySubjects()
    {
        // Authorization ya verificada por route middleware (role:profesor)
        
        $user = request()->user();
        $data = $this->subjectService->getSubjectsForTeacher($user);

        return $this->desdeServicio($data);
    }

    /**
     * GET /my-subjects-student
     * Obtener materias del estudiante autenticado
     */
    public function mySubjectsForStudent()
    {
        // Authorization ya verificada por route middleware (role:estudiante)
        
        $user = request()->user();
        $data = $this->subjectService->getSubjectsForStudent($user);

        return $this->desdeServicio($data);
    }

    /**
     * GET /subjects/{subject}/participantes
     * Obtener participantes de una materia
     */
    public function participantes(Subject $subject)
    {
        $this->authorize('viewParticipantes', $subject);
        
        try {
            $user = request()->user();
            $data = $this->subjectService->getParticipantes($subject, $user);

            // Con ?page= el servicio devuelve {data, meta}; sin paginar, la lista directa
            if (isset($data['data'])) {
                return $this->success($data['data'], null, $data['meta'] ?? []);
            }
            return $this->success($data);

        } catch (\Exception $e) {
            Log::error('Error en participantes: ' . $e->getMessage());
            
            return $this->error('Error al obtener participantes', 500);
        }
    }

    /**
     * POST /subjects/{subject}/sections/{section}/close
     * Ruta anterior: busca el curso y usa CursoController::cerrar
     * (la ruta nueva es POST /cursos/{curso}/cerrar).
     */
    public function closeCourse(Subject $subject, Section $section, Request $request)
    {
        $curso = $this->courseClosureService->cursoDe($subject->id, $section->id);

        if (!$curso) {
            return $this->sinCurso($request, 'No tienes autorización para cerrar esta materia', 'Esta materia no está asignada a la sección seleccionada');
        }

        return app(CursoController::class)->cerrar($request, $curso);
    }

    /**
     * POST /students/{student}/subjects/{subject}/sections/{section}/close
     * Ruta anterior: busca el curso y usa CursoController::cerrarEstudiante
     * (la ruta nueva es POST /cursos/{curso}/estudiantes/{student}/cerrar).
     */
    public function closeStudentCourse(Request $request, User $student, Subject $subject, Section $section)
    {
        if (!$student->isStudent()) {
            return $this->error('El usuario seleccionado no es un estudiante', 422);
        }

        $curso = $this->courseClosureService->cursoDe($subject->id, $section->id);

        if (!$curso) {
            // Igual que antes: solo el admin puede cerrar una materia que todavía
            // no tiene curso en esa sección (el curso se crea en ese momento)
            if (!\App\Support\AccesoCurso::esAdmin($request->user())) {
                return $this->error('No tienes autorización para cerrar este curso', 403);
            }
            $curso = \App\Models\Curso::obtenerOCrear($subject->id, $section->id);
        }

        return app(CursoController::class)->cerrarEstudiante($request, $curso, $student);
    }

    /**
     * Respuesta de las rutas anteriores cuando la materia no tiene curso en
     * esa sección: el admin recibe 422 (no se dicta ahí) y el resto 403,
     * igual que antes.
     */
    private function sinCurso(Request $request, string $mensajeSinPermiso, string $mensajeNoSeDicta)
    {
        return \App\Support\AccesoCurso::esAdmin($request->user())
            ? $this->error($mensajeNoSeDicta, 422)
            : $this->error($mensajeSinPermiso, 403);
    }

    /**
     * GET /subjects/{subject}/sections/{section}/status
     * Verificar si el curso ya fue cerrado
     */
    public function getCourseStatus(Subject $subject, Section $section)
    {
        $schoolYear = $section->schoolYear;
        
        if (!$schoolYear) {
            return $this->success(['is_closed' => false]);
        }

        $alreadyClosed = $this->courseClosureService->isCourseAlreadyClosedForSubject(
            $subject->id,
            $section->id,
            $schoolYear->id
        );

        $curso = $this->courseClosureService->cursoDe($subject->id, $section->id);

        return $this->success([
            'is_closed' => $alreadyClosed,
            'curso_id' => $curso?->id,
            'closed_at' => $curso?->closed_at?->toIso8601String(),
        ]);
    }

    /**
     * GET /admin/courses/pending-closure
     * Listar cursos pendientes de cierre para el admin.
     * Retorna materias+secciones que tienen estudiantes activos pero no han sido cerradas.
     */
    public function listPendingClosures(Request $request)
    {
        $this->authorize('viewAny', User::class);

        $schoolYearId = $request->query('school_year_id');
        $gradeId = $request->query('grade_id');
        $sectionId = $request->query('section_id');

        // Obtener todas las secciones con sus relaciones
        $sectionsQuery = Section::with(['grade', 'schoolYear']);

        if ($schoolYearId) {
            $sectionsQuery->where('school_year_id', $schoolYearId);
        }
        if ($gradeId) {
            $sectionsQuery->where('grade_id', $gradeId);
        }
        if ($sectionId) {
            $sectionsQuery->where('id', $sectionId);
        }

        $sections = $sectionsQuery->orderBy('grade_id')->orderBy('name')->get();

        $pendingCourses = [];

        foreach ($sections as $section) {
            // Obtener materias asignadas a esta sección (vía class_schedules)
            $subjectIds = \App\Models\ClassSchedule::where('section_id', $section->id)
                ->distinct()
                ->pluck('subject_id');

            $subjects = Subject::whereIn('id', $subjectIds)->get();

            foreach ($subjects as $subject) {
                $isClosed = $this->courseClosureService->isCourseAlreadyClosedForSubject(
                    $subject->id,
                    $section->id,
                    $section->school_year_id
                );

                // Contar estudiantes activos en esta materia+sección
                $studentCount = $this->courseClosureService->getStudentsForCourse($subject, $section)->count();

                // Obtener profesor de la materia
                $professor = $this->courseClosureService->getCourseProfessor($subject, $section);

                $pendingCourses[] = [
                    // Necesario para reabrir el curso desde la pantalla del admin
                    'curso_id' => $this->courseClosureService->cursoDe($subject->id, $section->id)?->id,
                    'subject_id' => $subject->id,
                    'subject_name' => $subject->name,
                    'section_id' => $section->id,
                    'section_name' => $section->name,
                    'grade_id' => $section->grade_id,
                    'grade_name' => $section->grade?->name,
                    'school_year_id' => $section->school_year_id,
                    'school_year_name' => $section->schoolYear?->name,
                    'is_closed' => $isClosed,
                    'student_count' => $studentCount,
                    'professor' => $professor
                        ? trim($professor->first_name . ' ' . $professor->last_name)
                        : 'Sin asignar',
                ];
            }
        }

        return $this->success($pendingCourses);
    }

    /**
     * GET /students/{student}/courses
     * Obtener historial académico del estudiante
     * 
     * Control de acceso: UserPolicy::verHistorial (admin, el propio
     * estudiante y los profesores que dictan en su sección)
     */
    public function getStudentCourses(User $student, Request $request)
    {
        // El historial (materias con "aprobado"/"reprobado") es privado.
        // Quién puede verlo: UserPolicy::verHistorial
        $this->authorize('verHistorial', $student);
        $canViewGrades = true;

        $courses = $this->courseClosureService->getStudentHistory($student->id);

        // Transformar respuesta según visibilidad
        $data = $courses->map(function ($course) use ($canViewGrades) {
            $item = [
                'subject' => $course->subject->name,
                'section' => $course->section->name,
                'school_year' => $course->schoolYear->name,
                'status' => $course->status,
                'closed_at' => $course->closed_at?->toDateString(),
            ];

            // Solo agregar final_grade si el usuario puede verlo
            if ($canViewGrades) {
                $item['final_grade'] = $course->final_grade;
                $item['parcial_grades'] = $course->parcial_grades ?? [];
                $item['total_score_obtained'] = $course->total_score_obtained;
                $item['total_score_possible'] = $course->total_score_possible;
                $item['passing_percentage'] = $course->passing_percentage;
                $item['profesor'] = $course->profesor?->first_name . ' ' . $course->profesor?->last_name;
                $item['closed_by'] = $course->closedBy?->first_name . ' ' . $course->closedBy?->last_name;
            }

            return $item;
        });

        return $this->success($data, null, ['can_view_grades' => $canViewGrades]);
    }
}
