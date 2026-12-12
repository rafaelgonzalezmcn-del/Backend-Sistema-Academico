<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGradeRequest;
use App\Http\Requests\UpdateGradeRequest;
use App\Http\Resources\GradeResource;
use App\Models\Grade;
use App\Services\GradeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class GradeController extends Controller
{
    const CACHE_TTL = 600; // 10 minutos

    public function __construct(private GradeService $gradeService)
    {
    }

    /**
     * Listar grados con paginación
     * Nota: Ya no se filtra por año lectivo (el grado es independiente del año)
     */
    public function index(Request $request)
    {
        // Rutas públicas - no requiere authorize
        $result = $this->gradeService->index($request->all());

        return $this->success(GradeResource::collection(collect($result['data']))->resolve(), null, [
                'current_page' => $result['current_page'],
                'last_page' => $result['last_page'],
                'total' => $result['total'],
                'per_page' => $result['per_page'],
            ]);
    }

    /**
     * Crear grado
     */
    public function store(StoreGradeRequest $request)
    {
        $this->authorize('create', Grade::class);

        $grade = $this->gradeService->create($request->validated());
        
        // Invalidar cache de grados
        Cache::forget('cache:grades:list');

        return $this->created(new GradeResource($grade), 'Grado creado correctamente');
    }

    /**
     * Ver grado
     */
    public function show(Grade $grade)
    {
        // Rutas públicas - no requiere authorize
        $grade = $this->gradeService->show($grade);

        return $this->success(new GradeResource($grade));
    }

    /**
     * Actualizar grado
     */
    public function update(UpdateGradeRequest $request, Grade $grade)
    {
        $this->authorize('update', $grade);

        $grade = $this->gradeService->update($grade, $request->validated());
        
        // Invalidar cache de grados
        Cache::forget('cache:grades:list');

        return $this->success(new GradeResource($grade), 'Grado actualizado correctamente');
    }

    /**
     * Eliminar grado (soft delete)
     */
    public function destroy(Grade $grade)
    {
        $this->authorize('delete', $grade);

        $this->gradeService->delete($grade);
        
        // Invalidar cache de grados
        Cache::forget('cache:grades:list');

        return $this->success(null, 'Grado eliminado correctamente');
    }
}
