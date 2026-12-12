<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Support\Facades\Cache;

/**
 * Panel de inicio del administrador. Los cálculos están en DashboardService.
 */
class AdminDashboardController extends Controller
{
    // v2: desde diciembre de 2026 en caché se guardan los datos (array), no la respuesta
    const CACHE_KEY = 'admin:dashboard:stats:v2';
    const CACHE_TTL = 300; // 5 minutos

    public function __construct(private DashboardService $dashboard)
    {
    }

    /**
     * GET /api/admin/dashboard/stats
     */
    public function stats()
    {
        return $this->success(
            Cache::remember(self::CACHE_KEY, self::CACHE_TTL, fn () => $this->dashboard->estadisticasAdmin())
        );
    }
}
