<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Curso;
use App\Models\Grade;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\StudentCourse;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Cálculo de las estadísticas de los paneles de inicio (admin y profesor).
 *
 * Antes estas consultas estaban escritas dentro de AdminDashboardController y
 * TeacherDashboardController (hallazgo AR-5). Los controladores ahora solo
 * guardan el resultado en caché y lo devuelven.
 *
 * Las estadísticas del profesor se calculan por curso (curso_id) y no por
 * "materia + sección" (hallazgo AR-8). El resultado es el mismo porque cada
 * horario y cada registro del historial están enlazados a su curso.
 */
class DashboardService
{
    /** Estados del historial que indican que el curso ya se cerró para ese estudiante. */
    private const ESTADOS_CERRADOS = ['aprobado', 'reprobado', 'concluido', 'retirado'];

    // ------------------------------------------------------------------
    // Panel del administrador
    // ------------------------------------------------------------------

    public function estadisticasAdmin(): array
    {
        $activeYear = SchoolYear::where('active', true)->first();
        $activeYearId = $activeYear?->id;

        $estudiantesActivos = fn () => User::whereHas('role', fn ($q) => $q->where('name', 'estudiante'))
            ->where('activo', true);

        // Tasa de aprobación del año activo: aprobados / cerrados * 100
        $approvalRate = null;
        $approvedCount = 0;
        $closedCount = 0;

        if ($activeYearId) {
            $closedCount = StudentCourse::where('school_year_id', $activeYearId)
                ->whereIn('status', ['aprobado', 'reprobado'])
                ->count();

            $approvedCount = StudentCourse::where('school_year_id', $activeYearId)
                ->where('status', 'aprobado')
                ->count();

            $approvalRate = $closedCount > 0
                ? round(($approvedCount / $closedCount) * 100, 1)
                : null;
        }

        $unassignedIds = $estudiantesActivos()->whereNull('section_id')->pluck('id')->toArray();
        $promotionEligibleIds = $activeYearId ? $this->idsElegiblesParaPromocion($activeYearId) : [];

        return [
            'active_students' => $estudiantesActivos()->count(),
            'active_teachers' => User::whereHas('role', fn ($q) => $q->where('name', 'profesor'))
                ->where('activo', true)
                ->count(),
            'pending_closures' => StudentCourse::where('status', 'cursando')->count(),
            'approval_rate' => $approvalRate,
            'approved_count' => $approvedCount,
            'closed_count' => $closedCount,
            'full_sections' => $this->seccionesCasiLlenas(),
            'total_sections' => Section::count(),
            'total_grades' => Grade::count(),
            'total_subjects' => Subject::count(),
            'total_school_years' => SchoolYear::whereNull('deleted_at')->count(),
            'total_activity_logs' => ActivityLog::count(),
            'active_school_year' => $activeYear?->name,
            'active_school_year_id' => $activeYearId,
            'unassigned_students' => count($unassignedIds),
            'promotion_eligible' => count($promotionEligibleIds),
            // IDs para ir directo desde las alertas del panel
            'unassigned_student_ids' => $unassignedIds,
            'promotion_eligible_ids' => $promotionEligibleIds,
        ];
    }

    /** Secciones con el 90 % o más de su cupo ocupado. */
    private function seccionesCasiLlenas(): int
    {
        return Section::whereNotNull('max_capacity')
            ->where('max_capacity', '>', 0)
            ->withCount(['students as inscritos' => fn ($q) => $q
                ->where('activo', true)
                ->whereHas('role', fn ($r) => $r->where('name', 'estudiante'))])
            ->get()
            ->filter(fn ($s) => $s->inscritos >= $s->max_capacity * 0.9)
            ->count();
    }

    /**
     * Estudiantes activos con al menos un curso aprobado o concluido en el año
     * y ninguno reprobado.
     */
    private function idsElegiblesParaPromocion(int $schoolYearId): array
    {
        return User::whereHas('role', fn ($q) => $q->where('name', 'estudiante'))
            ->where('activo', true)
            ->whereNotNull('section_id')
            ->whereHas('studentCourses', fn ($q) => $q
                ->where('school_year_id', $schoolYearId)
                ->whereIn('status', ['aprobado', 'concluido']))
            ->whereDoesntHave('studentCourses', fn ($q) => $q
                ->where('school_year_id', $schoolYearId)
                ->where('status', 'reprobado'))
            ->pluck('id')
            ->toArray();
    }

    // ------------------------------------------------------------------
    // Panel del profesor
    // ------------------------------------------------------------------

    /** Resumen de inicio: cursos, estudiantes, cursos cerrados y abiertos. */
    public function resumenProfesor(User $profesor): array
    {
        $cursos = $this->cursosDelProfesor($profesor);

        $estudiantes = $cursos
            ->flatMap(fn (Curso $c) => $c->section->students()->pluck('users.id'))
            ->unique();

        $cerrados = $cursos->filter(fn (Curso $c) => $c->estaCerrado())->count();

        return [
            'summary' => [
                'total_courses' => $cursos->count(),
                'total_students' => $estudiantes->count(),
                'closed_courses' => $cerrados,
                'open_courses' => $cursos->count() - $cerrados,
            ],
        ];
    }

    /** Estadísticas de notas por curso del profesor. */
    public function estadisticasCursosProfesor(User $profesor): array
    {
        return [
            'courses' => $this->cursosDelProfesor($profesor)
                ->map(fn (Curso $c) => $this->estadisticasCurso($c))
                ->values()
                ->all(),
        ];
    }

    /**
     * Cursos donde el profesor tiene al menos un horario (igual que antes,
     * cuando se buscaban sus horarios). Se ignoran los de secciones eliminadas.
     */
    private function cursosDelProfesor(User $profesor): Collection
    {
        return Curso::whereHas('horarios', fn ($q) => $q->where('teacher_id', $profesor->id))
            ->with(['subject', 'section.schoolYear'])
            // Mismo orden que antes: según el primer horario creado de cada curso
            ->withMin('horarios', 'id')
            ->orderBy('horarios_min_id')
            ->get()
            ->filter(fn (Curso $c) => $c->section !== null && $c->section->school_year_id !== null)
            ->values();
    }

    private function estadisticasCurso(Curso $curso): array
    {
        $section = $curso->section;

        $totalEstudiantes = User::where('section_id', $section->id)
            ->whereHas('role', fn ($q) => $q->where('name', 'estudiante'))
            ->count();

        $registros = StudentCourse::where('curso_id', $curso->id)->get();

        $notas = $registros->whereNotNull('final_grade')->pluck('final_grade');
        $conNota = $notas->count();
        $aprobados = $registros->where('status', 'aprobado')->count();
        $reprobados = $registros->whereIn('status', ['reprobado', 'retirado'])->count();

        return [
            'curso_id' => $curso->id,
            'subject_id' => $curso->subject_id,
            'subject_name' => $curso->subject?->name,
            'section_id' => $section->id,
            'section_name' => $section->name,
            'school_year' => $section->schoolYear?->name,
            'total_students' => $totalEstudiantes,
            'registered_students' => $registros->count(),
            'average_grade' => $conNota > 0 ? round($notas->avg(), 2) : null,
            'approved_count' => $aprobados,
            'failed_count' => $reprobados,
            'approved_percentage' => $conNota > 0 ? round(($aprobados / $conNota) * 100, 1) : 0,
            'failed_percentage' => $conNota > 0 ? round(($reprobados / $conNota) * 100, 1) : 0,
            'status' => $curso->estado,
        ];
    }
}
