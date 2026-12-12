<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Panel de inicio del profesor. Los cálculos están en DashboardService.
 *
 * Las rutas tienen el middleware role:profesor, así que aquí solo llegan
 * profesores. Antes este controlador tenía además una versión para el admin
 * y una respuesta 403 que nunca se usaban, porque la ruta ya las bloqueaba
 * (hallazgo AR-6: el permiso se comprueba en un solo lugar).
 */
class TeacherDashboardController extends Controller
{
    const CACHE_TTL = 300; // 5 minutos

    public function __construct(private DashboardService $dashboard)
    {
    }

    /**
     * GET /api/teacher/dashboard
     */
    public function dashboard(Request $request)
    {
        $profesor = $request->user();

        return $this->success(Cache::remember(
            "teacher:dashboard:{$profesor->id}:v5",
            self::CACHE_TTL,
            fn () => $this->dashboard->resumenProfesor($profesor)
        ));
    }

    /**
     * GET /api/teacher/courses/stats
     */
    public function courseStats(Request $request)
    {
        $profesor = $request->user();

        return $this->success(Cache::remember(
            "teacher:courses:stats:{$profesor->id}:v5",
            self::CACHE_TTL,
            fn () => $this->dashboard->estadisticasCursosProfesor($profesor)
        ));
    }
}
