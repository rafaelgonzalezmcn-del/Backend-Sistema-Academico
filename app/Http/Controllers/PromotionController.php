<?php

namespace App\Http\Controllers;

use App\Http\Requests\PromoteSectionRequest;
use App\Http\Requests\PromoteStudentRequest;
use App\Http\Requests\CheckBatchEligibilityRequest;
use App\Services\PromotionService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PromotionController extends Controller
{
    protected PromotionService $promotionService;

    public function __construct(PromotionService $promotionService)
    {
        $this->promotionService = $promotionService;
    }

    /**
     * GET /admin/students/{student}/promotion-eligibility
     * Verificar elegibilidad de promoción para un estudiante.
     * Solo accesible para admin.
     */
    public function checkEligibility(int $studentId, Request $request)
    {
        $this->authorize('viewAny', \App\Models\User::class);

        $schoolYearId = $request->query('school_year_id');

        $result = $this->promotionService->checkEligibility($studentId, $schoolYearId);

        return $this->success($result);
    }

    /**
     * POST /admin/promotions/check-batch-eligibility
     * Verificar elegibilidad de múltiples estudiantes en una sola petición.
     * Solo accesible para admin.
     */
    public function checkBatchEligibility(CheckBatchEligibilityRequest $request)
    {
        $this->authorize('viewAny', \App\Models\User::class);

        $results = [];
        foreach ($request->student_ids as $studentId) {
            $results[$studentId] = $this->promotionService->checkEligibility(
                $studentId,
                $request->query('school_year_id')
            );
        }

        return $this->success($results);
    }

    /**
     * POST /admin/students/{student}/promote
     * Promover un estudiante al siguiente grado o repetir grado.
     * Solo accesible para admin.
     */
    public function promoteStudent(int $studentId, PromoteStudentRequest $request)
    {
        $this->authorize('viewAny', \App\Models\User::class);

        try {
            $result = $this->promotionService->promoteStudent(
                $studentId,
                $request->target_section_id,
                $request->move_type,
                $request->observations
            );

            return $this->success($result, $request->move_type === 'repeat'
                    ? 'Estudiante asignado para repetir grado exitosamente'
                    : 'Estudiante promocionado exitosamente');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error(\App\Support\MensajeError::seguro($e, 'No se pudo completar la promoción.'), 422);
        }
    }

    /**
     * POST /admin/sections/{section}/promote-all
     * Promover masivamente todos los estudiantes elegibles de una sección.
     * Solo accesible para admin.
     */
    public function promoteSection(int $sectionId, PromoteSectionRequest $request)
    {
        $this->authorize('viewAny', \App\Models\User::class);

        try {
            $result = $this->promotionService->promoteSection(
                $sectionId,
                $request->target_grade_id,
                $request->move_type,
                $request->observations
            );

            return $this->success($result, "Promoción masiva completada: {$result['promoted']} promovidos, {$result['skipped']} saltados");
        } catch (\Exception $e) {
            return $this->error(\App\Support\MensajeError::seguro($e, 'No se pudo completar la promoción.'), 422);
        }
    }
}
