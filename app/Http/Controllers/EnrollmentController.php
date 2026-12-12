<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEnrollmentRequest;
use App\Http\Resources\UserResource;
use App\Services\EnrollmentService;
use App\Models\User;
use Illuminate\Http\Request;

class EnrollmentController extends Controller
{
    public function __construct(
        private EnrollmentService $enrollmentService
    ) {}

    /**
     * POST /admin/enrollments
     * Matricular estudiante (nuevo o existente) en una sección.
     * Operación transaccional.
     */
    public function enroll(StoreEnrollmentRequest $request)
    {
        $this->authorize('create', User::class);

        // Validación y limpieza de datos: StoreEnrollmentRequest
        $all = $request->validated();
        $isNew = $request->isNewStudent();

        try {
            $sectionId = $all['section_id'];

            if ($isNew) {
                $studentData = [
                    'first_name' => $all['first_name'],
                    'last_name' => $all['last_name'] ?? null,
                    'email' => $all['email'],
                    'password' => $all['password'],
                    'identification_number' => $all['identification_number'] ?? null,
                    'phone' => $all['phone'] ?? null,
                ];
                $user = $this->enrollmentService->enroll($studentData, $sectionId);
            } else {
                $studentId = $all['student_id'];
                $existingUser = User::find($studentId);
                if (!$existingUser) {
                    return $this->error('El estudiante seleccionado no existe', 404);
                }
                $user = $this->enrollmentService->enroll(null, $sectionId, $existingUser);
            }

            return $this->created(new UserResource($user), $isNew
                    ? 'Estudiante matriculado exitosamente'
                    : 'Estudiante re-matriculado exitosamente');

        } catch (\Exception $e) {
            return $this->error(\App\Support\MensajeError::seguro($e, 'No se pudo completar la matrícula.'), 409);
        }
    }

    /**
     * GET /admin/enrollments/available-sections
     * Obtener secciones con cupo disponible para el wizard.
     */
    public function availableSections(Request $request)
    {
        $this->authorize('viewAny', User::class);

        $schoolYearId = $request->query('school_year_id');
        $gradeId = $request->query('grade_id');

        $sections = $this->enrollmentService->getAvailableSections($schoolYearId, $gradeId);

        return $this->success($sections);
    }

    /**
     * GET /admin/enrollments/check-student/{studentId}
     * Verificar matrícula existente de un estudiante en el año activo.
     */
    public function checkStudent(Request $request, int $studentId)
    {
        $this->authorize('viewAny', User::class);

        $activeYear = \App\Models\SchoolYear::where('active', true)->first();
        if (!$activeYear) {
            return $this->error('No hay año lectivo activo', 400);
        }

        $existing = $this->enrollmentService->checkExistingEnrollment($studentId, $activeYear->id);

        return $this->success([
                'has_enrollment' => $existing !== null,
                'current_enrollment' => $existing,
            ]);
    }
}
