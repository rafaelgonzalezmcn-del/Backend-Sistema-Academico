<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\SchoolYear;
use App\Traits\LogsActivity;
use App\Models\StudentCourse;
use App\Models\Subject;
use App\Models\User;
use App\Models\Entrega;
use App\Models\ClassSchedule;
use App\Models\Section;
use App\Models\Parcial;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourseClosureService
{
    use LogsActivity;

    const STATUS_CURSANDO = 'cursando';
    const STATUS_APROBADO = 'aprobado';
    const STATUS_REPROBADO = 'reprobado';
    const STATUS_CONCLUIDO = 'concluido';
    const STATUS_RETIRADO = 'retirado';
    
    // Porcentaje mínimo para aprobar (70%)
    const PASSING_PERCENTAGE = 70.00;

    /**
     * Cierre del curso completo (todos los estudiantes de la sección).
     *
     * - Calcula y guarda la nota oficial de cada estudiante en el historial.
     * - Respeta a los estudiantes que ya se cerraron uno por uno: no
     *   recalcula ni sobrescribe su nota.
     * - Marca el curso como CERRADO: desde ese momento es de solo lectura.
     *
     * Todo ocurre en una transacción: si falla un estudiante, no se guarda nada.
     */
    public function closeCourseMassive(
        Subject $subject,
        Section $section,
        User $profesor,
        array $options = []
    ): array {
        $schoolYear = $this->anioLectivoDe($section);
        $students = $this->getStudentsForCourse($subject, $section);

        if ($students->isEmpty()) {
            throw ValidationException::withMessages([
                'students' => 'No hay estudiantes en esta materia'
            ]);
        }

        $courseProfessor = $this->getCourseProfessor($subject, $section);
        $curso = Curso::obtenerOCrear($subject->id, $section->id, $courseProfessor?->id);

        if ($curso->estaCerrado()) {
            throw ValidationException::withMessages([
                'course' => 'Este curso ya fue cerrado y no puede modificarse'
            ]);
        }

        return DB::transaction(function () use ($curso, $subject, $section, $schoolYear, $profesor, $options, $students, $courseProfessor) {
            // Bloquea la fila del curso: dos cierres simultáneos no pueden pasar a la vez
            $curso = Curso::lockForUpdate()->find($curso->id);
            if ($curso->estaCerrado()) {
                throw ValidationException::withMessages([
                    'course' => 'Este curso ya fue cerrado y no puede modificarse'
                ]);
            }

            $procesados = 0;
            $yaCerrados = 0;

            foreach ($students as $student) {
                $registro = $this->registroDelEstudiante($student->id, $subject->id, $section->id, $schoolYear->id);

                if ($registro && $registro->isClosed()) {
                    $yaCerrados++; // se cerró individualmente antes: se respeta
                    continue;
                }

                $this->guardarNotaOficial(
                    $student, $subject, $section, $schoolYear, $curso,
                    $courseProfessor, $profesor, $options['observations'] ?? null
                );
                $procesados++;
            }

            $curso->update([
                'estado' => Curso::ESTADO_CERRADO,
                'closed_at' => now(),
                'closed_by_user_id' => $profesor->id,
            ]);

            $this->logActivity($this->logEvent('curso', 'closed'), $curso, null, true);

            return [
                'message' => 'Curso cerrado correctamente',
                'processed_students' => $procesados,
                'already_closed_students' => $yaCerrados,
                'total_students' => $students->count(),
                'errors' => []
            ];
        });
    }

    /**
     * Cierre de UN estudiante (por ejemplo, un retiro antes de fin de año).
     *
     * Guarda la nota oficial solo de ese estudiante. El curso sigue abierto
     * para los demás; después se cierra el curso completo con normalidad.
     */
    public function closeCourseForStudent(
        User $student,
        Subject $subject,
        Section $section,
        User $profesor,
        array $options = []
    ): StudentCourse {
        $schoolYear = $this->anioLectivoDe($section);

        if ((int) $student->section_id !== (int) $section->id) {
            throw ValidationException::withMessages([
                'student' => 'El estudiante no pertenece a esta sección'
            ]);
        }

        $courseProfessor = $this->getCourseProfessor($subject, $section);
        $curso = Curso::obtenerOCrear($subject->id, $section->id, $courseProfessor?->id);

        if ($curso->estaCerrado()) {
            throw ValidationException::withMessages([
                'course' => 'Este curso ya fue cerrado y no puede modificarse'
            ]);
        }

        $registro = $this->registroDelEstudiante($student->id, $subject->id, $section->id, $schoolYear->id);
        if ($registro && $registro->isClosed()) {
            throw ValidationException::withMessages([
                'student' => 'El curso ya fue cerrado para este estudiante'
            ]);
        }

        $registro = $this->guardarNotaOficial(
            $student, $subject, $section, $schoolYear, $curso,
            $courseProfessor, $profesor, $options['observations'] ?? null
        );

        $this->logActivity($this->logEvent('curso', 'student_closed'), $registro, null, true);

        return $registro;
    }

    /**
     * Reabrir un curso cerrado (solo administrador).
     *
     * Las notas oficiales se anulan y el curso vuelve a aceptar cambios;
     * al cerrarlo de nuevo se recalculan. Las notas anteriores y el motivo
     * quedan guardados en el registro de actividad, así no se pierde nada.
     *
     * No se permite si algún estudiante ya cambió de sección (por ejemplo,
     * fue promovido): reabrir mezclaría su historial con su curso actual.
     */
    public function reabrir(Curso $curso, User $admin, string $motivo): Curso
    {
        if (!$curso->estaCerrado()) {
            throw ValidationException::withMessages([
                'course' => 'Este curso no está cerrado'
            ]);
        }

        $movidos = StudentCourse::where('curso_id', $curso->id)
            ->whereHas('student', fn ($q) => $q->where(fn ($w) => $w
                ->whereNull('section_id')
                ->orWhere('section_id', '!=', $curso->section_id)))
            ->count();

        if ($movidos > 0) {
            throw ValidationException::withMessages([
                'course' => "No se puede reabrir: {$movidos} estudiante(s) de este curso ya no pertenecen a la sección "
                    . '(por ejemplo, fueron promovidos). Reabrirlo cambiaría su historial académico.'
            ]);
        }

        return DB::transaction(function () use ($curso, $admin, $motivo) {
            $curso = Curso::lockForUpdate()->find($curso->id);

            $registros = StudentCourse::where('curso_id', $curso->id)
                ->where('status', '!=', self::STATUS_CURSANDO)
                ->get();

            // Lo que había antes, para el registro de actividad
            $anterior = [
                'motivo' => $motivo,
                'reabierto_por' => $admin->id,
                'cerrado_el' => $curso->closed_at?->toIso8601String(),
                'cerrado_por' => $curso->closed_by_user_id,
                'notas_anuladas' => $registros->map(fn ($r) => [
                    'student_id' => $r->student_id,
                    'status' => $r->status,
                    'final_grade' => $r->final_grade,
                    'total_score_obtained' => $r->total_score_obtained,
                    'total_score_possible' => $r->total_score_possible,
                    'parcial_grades' => $r->parcial_grades,
                    'closed_at' => $r->closed_at?->toDateString(),
                ])->values()->all(),
            ];

            StudentCourse::whereIn('id', $registros->pluck('id'))->update([
                'status' => self::STATUS_CURSANDO,
                'final_grade' => null,
                'parcial_grades' => null,
                'total_score_obtained' => null,
                'total_score_possible' => null,
                'closed_at' => null,
                'closed_by_user_id' => null,
            ]);

            $curso->update([
                'estado' => Curso::ESTADO_ABIERTO,
                'closed_at' => null,
                'closed_by_user_id' => null,
            ]);

            $this->logActivity($this->logEvent('curso', 'reopened'), $curso, $anterior, true);

            return $curso->fresh();
        });
    }

    /** Año lectivo de la sección; error claro si no tiene. */
    private function anioLectivoDe(Section $section): SchoolYear
    {
        $schoolYear = $section->schoolYear;

        if (!$schoolYear) {
            throw ValidationException::withMessages([
                'section' => 'La sección no tiene año lectivo asignado'
            ]);
        }

        return $schoolYear;
    }

    /** Registro del historial de un estudiante en un curso y año. */
    private function registroDelEstudiante(int $studentId, int $subjectId, int $sectionId, int $schoolYearId): ?StudentCourse
    {
        return StudentCourse::where('student_id', $studentId)
            ->where('subject_id', $subjectId)
            ->where('section_id', $sectionId)
            ->where('school_year_id', $schoolYearId)
            ->first();
    }

    /**
     * Calcula y guarda la nota oficial de un estudiante.
     * Si ya existe su registro (curso reabierto) se actualiza; si no, se crea.
     */
    private function guardarNotaOficial(
        User $student,
        Subject $subject,
        Section $section,
        SchoolYear $schoolYear,
        Curso $curso,
        ?User $courseProfessor,
        User $cerradoPor,
        ?string $observaciones
    ): StudentCourse {
        $gradeData = $this->calculateFinalGrade($student->id, $subject->id, $curso);

        return StudentCourse::updateOrCreate(
            [
                'student_id' => $student->id,
                'subject_id' => $subject->id,
                'section_id' => $section->id,
                'school_year_id' => $schoolYear->id,
            ],
            [
                'curso_id' => $curso->id,
                'profesor_id' => $courseProfessor?->id,
                'final_grade' => $gradeData['percentage'] ?? null,
                'parcial_grades' => $gradeData['parciales'] ?? [],
                'total_score_obtained' => $gradeData['total_obtained'] ?? null,
                'total_score_possible' => $gradeData['total_possible'] ?? null,
                'passing_percentage' => self::PASSING_PERCENTAGE,
                'status' => $this->determineStatus($gradeData),
                'observations' => $observaciones,
                'closed_at' => now()->toDateString(),
                'closed_by_user_id' => $cerradoPor->id,
            ]
        );
    }

    /** Curso de una materia en una sección (null si no existe). */
    public function cursoDe(int $subjectId, int $sectionId): ?Curso
    {
        return Curso::where('subject_id', $subjectId)->where('section_id', $sectionId)->first();
    }

    /**
     * Lo que conviene revisar antes de cerrar un curso:
     * - tareas cuya fecha límite todavía no llega (los estudiantes aún podrían entregar)
     * - estudiantes sin ninguna nota en el curso
     *
     * Antes el curso se cerraba sin ningún aviso, aunque hubiera tareas abiertas.
     */
    public function advertenciasCierre(Curso $curso): array
    {
        $tareasAbiertas = \App\Models\Tarea::whereHas('modulo', fn ($q) => $q->where('curso_id', $curso->id))
            ->where('fecha_limite', '>', now())
            ->orderBy('fecha_limite')
            ->get(['id', 'titulo', 'fecha_limite'])
            ->map(fn ($t) => [
                'id' => $t->id,
                'titulo' => $t->titulo,
                'fecha_limite' => $t->fecha_limite?->toIso8601String(),
            ])->values()->all();

        $conNota = Entrega::whereNotNull('nota')
            ->whereHas('tarea.modulo', fn ($q) => $q->where('curso_id', $curso->id))
            ->distinct()
            ->pluck('estudiante_id');

        $sinNotas = \App\Support\AccesoCurso::estudiantes($curso)
            ->whereNotIn('id', $conNota)
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name'])
            ->map(fn ($u) => [
                'id' => $u->id,
                'nombre' => trim($u->first_name . ' ' . $u->last_name),
            ])->values()->all();

        return [
            'tareas_abiertas' => $tareasAbiertas,
            'estudiantes_sin_notas' => $sinNotas,
        ];
    }

    /** Curso de la materia en la sección donde está hoy el estudiante. */
    private function cursoActualDelEstudiante(int $studentId, int $subjectId): ?Curso
    {
        $sectionId = User::whereKey($studentId)->value('section_id');

        return $sectionId ? $this->cursoDe($subjectId, (int) $sectionId) : null;
    }

    /**
     * Obtener estudiantes de la materia+sección
     */
    public function getStudentsForCourse(Subject $subject, Section $section)
    {
        return $subject->estudiantes()
            ->where('section_id', $section->id)
            ->get();
    }

    /**
     * VERIFICACIÓN GLOBAL: ¿El curso ya fue cerrado?
     * Retorna true si existe ALGÚN registro con status != 'cursando'
     */
    public function isCourseAlreadyClosedForSubject(
        int $subjectId,
        int $sectionId,
        int $schoolYearId
    ): bool {
        // El estado oficial vive en el curso. Un cierre individual de un
        // estudiante NO cierra el curso para los demás.
        $curso = $this->cursoDe($subjectId, $sectionId);

        if ($curso) {
            return $curso->estaCerrado();
        }

        // Sin curso (datos muy antiguos): se mira el historial
        return StudentCourse::where('subject_id', $subjectId)
            ->where('section_id', $sectionId)
            ->where('school_year_id', $schoolYearId)
            ->where('status', '!=', self::STATUS_CURSANDO)
            ->exists();
    }

    /**
     * Calcular la nota final de la materia con el MISMO cálculo que "Mis notas"
     * (NotaService): cada parcial se calcula con sus parámetros y porcentajes,
     * y la nota final es la suma de los parciales de todos los módulos.
     *
     * Antes se sumaban todos los puntos y se dividía entre los puntos posibles,
     * sin pesos: un estudiante podía ver 7/10 (aprueba) en "Mis notas" y quedar
     * reprobado con 66,67 % al cerrar el curso.
     *
     * Retorna null si el estudiante no tiene ninguna entrega calificada.
     *
     * @return array{total_obtained: float, total_possible: float, percentage: float, final_grade: float, parciales: array}|null
     */
    public function calculateFinalGrade(int $studentId, int $subjectId, ?Curso $curso = null): ?array
    {
        // La nota se calcula sobre UN curso (materia + sección), no sobre
        // toda la materia. Si no se indica, se usa el curso de la sección
        // actual del estudiante.
        $curso ??= $this->cursoActualDelEstudiante($studentId, $subjectId);
        $cursoId = $curso?->id;

        $tieneCalificaciones = Entrega::where('estudiante_id', $studentId)
            ->whereNotNull('nota')
            ->whereHas('tarea.modulo', fn ($q) => $cursoId
                ? $q->where('curso_id', $cursoId)
                : $q->whereHas('curso', fn ($c) => $c->where('subject_id', $subjectId)))
            ->exists();

        if (!$tieneCalificaciones) {
            return null;
        }

        $parciales = $this->parcialesEvaluables($subjectId, $cursoId);

        $notaService = app(NotaService::class);
        $totalObtained = 0.0;
        $totalPossible = 0.0;
        $detalleParciales = [];

        foreach ($parciales as $parcial) {
            $resultado = $notaService->calcularNotaParcial($studentId, $parcial);
            $nota = (float) ($resultado['nota_final'] ?? 0);
            $maxima = (float) ($parcial->nota_maxima ?? 100);

            $totalObtained += $nota;
            $totalPossible += $maxima;

            $detalleParciales[] = [
                'parcial_id' => $parcial->id,
                'parcial_nombre' => $parcial->nombre,
                // null = el parcial todavía no tiene calificaciones
                'nota' => empty($resultado['detalles']) ? null : round($nota, 2),
                'nota_maxima' => $maxima,
                'porcentaje_obtenido' => $maxima > 0 ? round(($nota / $maxima) * 100, 2) : 0,
            ];
        }

        if ($totalPossible <= 0) {
            return null;
        }

        $percentage = round(($totalObtained / $totalPossible) * 100, 2);

        return [
            'total_obtained' => round($totalObtained, 2),
            'total_possible' => round($totalPossible, 2),
            'percentage' => $percentage,
            'final_grade' => $percentage,
            'parciales' => $detalleParciales,
        ];
    }

    /**
     * Determinar estado basado en porcentaje de aprobación (70%)
     * 
     * @param array|null $gradeData Datos del calculateFinalGrade
     * @return string Estado del curso
     */
    public function determineStatus(?array $gradeData): string
    {
        // Si no hay datos de nota → concludeido
        if ($gradeData === null) {
            return self::STATUS_CONCLUIDO;
        }

        $percentage = $gradeData['percentage'];
        $passingPercentage = self::PASSING_PERCENTAGE; // 70%

        // Comparar contra el porcentaje mínimo
        if ($percentage >= $passingPercentage) {
            return self::STATUS_APROBADO;
        }
        
        return self::STATUS_REPROBADO;
    }

    /**
     * Determinar estadolegacy (para compatibilidad) - acepta float
     * @deprecated Usar determineStatus con array
     */
    public function determineStatusLegacy(?float $grade): string
    {
        if ($grade === null) {
            return self::STATUS_CONCLUIDO;
        }

        return $grade >= self::PASSING_PERCENTAGE
            ? self::STATUS_APROBADO
            : self::STATUS_REPROBADO;
    }

    /**
     * Parciales que cuentan para la nota de una materia: los de sus módulos
     * que tienen al menos una tarea. Un parcial sin tareas (ej.: el
     * "Parcial 2" creado por defecto y nunca usado) no cuenta; si contara,
     * restaría su nota máxima a todos los estudiantes.
     */
    public function parcialesEvaluables(int $subjectId, ?int $cursoId = null)
    {
        return Parcial::with('parametros')
            ->whereHas('modulo', fn ($q) => $cursoId
                ? $q->where('curso_id', $cursoId)
                : $q->whereHas('curso', fn ($c) => $c->where('subject_id', $subjectId)))
            ->whereExists(fn ($q) => $q->from('tareas')
                ->whereColumn('tareas.parcial_id', 'parciales.id')
                ->whereNull('tareas.deleted_at'))
            ->orderBy('modulo_id')
            ->orderBy('numero')
            ->get();
    }

    /**
     * Notas por parcial (mismo cálculo ponderado que "Mis notas")
     */
    public function calculateParcialGrades(int $studentId, int $subjectId): array
    {
        return $this->calculateFinalGrade($studentId, $subjectId)['parciales'] ?? [];
    }

    /**
     * Obtener notas de un estudiante para un parcial específico
     */
    private function getEstudianteNotas(int $studentId, int $parcialId): array
    {
        // Aquí implementas la lógica de cálculo de notas por parcial
        // Por ahora, retornamos la nota del parcial si existe
        
        $parcial = Parcial::with('parametros')->find($parcialId);
        
        if (!$parcial) {
            return ['nota_final' => null, 'porcentaje' => 0];
        }

        $sumaPonderada = 0;
        $totalPorcentaje = 0;

        foreach ($parcial->parametros as $parametro) {
            // Obtener entregas del estudiante para este parámetro
            $entregas = Entrega::where('estudiante_id', $studentId)
                ->whereHas('tarea', function ($query) use ($parametro) {
                    $query->where('parametro_id', $parametro->id);
                })
                ->whereNotNull('nota')
                ->get();

            if ($entregas->isNotEmpty()) {
                // Calcular promedio del parámetro
                $notaParametro = $entregas->avg('nota');
                
                // Ponderar según el porcentaje del parámetro
                $ponderacion = ($notaParametro / 100) * $parametro->porcentaje;
                $sumaPonderada += $ponderacion;
                $totalPorcentaje += $parametro->porcentaje;
            }
        }

        // Calcular nota final del parcial (en escala de nota_maxima)
        $notaFinal = $totalPorcentaje > 0 
            ? ($sumaPonderada / $totalPorcentaje) * ($parcial->nota_maxima ?? 100)
            : null;

        return [
            'nota_final' => $notaFinal ? round($notaFinal, 2) : null,
            'porcentaje' => $sumaPonderada
        ];
    }

    /**
     * Obtener profesor de la materia
     */
    public function getCourseProfessor(Subject $subject, Section $section): ?User
    {
        // El titular oficial está en el curso (AR-8); si no hay curso, en el horario
        $curso = $this->cursoDe($subject->id, $section->id);
        if ($curso?->teacher) {
            return $curso->teacher;
        }

        $schedule = ClassSchedule::where('subject_id', $subject->id)
            ->where('section_id', $section->id)
            ->first();

        return $schedule?->teacher;
    }

    /**
     * Obtener historial académico del estudiante
     */
    public function getStudentHistory(int $studentId, ?int $schoolYearId = null)
    {
        $query = StudentCourse::with(['subject', 'section', 'schoolYear', 'profesor', 'closedBy'])
            ->where('student_id', $studentId)
            ->orderBy('closed_at', 'desc');

        if ($schoolYearId) {
            $query->where('school_year_id', $schoolYearId);
        }

        return $query->get();
    }
}
