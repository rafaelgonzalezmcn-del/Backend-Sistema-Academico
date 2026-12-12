<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSchoolYearRequest;
use App\Http\Requests\UpdateSchoolYearRequest;
use App\Http\Resources\SchoolYearResource;
use App\Models\SchoolYear;
use App\Services\SchoolYearService;
use Illuminate\Http\Request;

class SchoolYearController extends Controller
{
    public function __construct(private SchoolYearService $schoolYearService)
    {
    }

    /**
     * Listar años lectivos
     */
    public function index(Request $request)
    {
        // Rutas públicas - no requiere authorize
        // Si solo se necesita el conteo
        if ($request->has('count_only')) {
            return $this->success(['total' => $this->schoolYearService->count($request->all())]);
        }

        $schoolYears = $this->schoolYearService->index($request->all());
        
        $schoolYearsData = SchoolYearResource::collection($schoolYears)->resolve();
        
        return $this->success($schoolYearsData, null, [
                'current_page' => $schoolYears->currentPage(),
                'last_page' => $schoolYears->lastPage(),
                'total' => $schoolYears->total(),
                'per_page' => $schoolYears->perPage(),
            ]);
    }

    /**
     * Crear año lectivo
     */
    public function store(StoreSchoolYearRequest $request)
    {
        $this->authorize('create', SchoolYear::class);

        $schoolYear = $this->schoolYearService->create($request->validated());

        return $this->created(new SchoolYearResource($schoolYear), 'Año lectivo creado correctamente');
    }

    /**
     * Ver año lectivo
     */
    public function show(SchoolYear $schoolYear)
    {
        // Rutas públicas - no requiere authorize
        return $this->success(new SchoolYearResource($this->schoolYearService->show($schoolYear)));
    }

    /**
     * Actualizar año lectivo
     */
    public function update(UpdateSchoolYearRequest $request, SchoolYear $schoolYear)
    {
        $this->authorize('update', $schoolYear);

        $schoolYear = $this->schoolYearService->update($schoolYear, $request->validated());

        return $this->success(new SchoolYearResource($schoolYear), 'Año lectivo actualizado correctamente');
    }

    /**
     * Activar año lectivo
     */
    public function activate($id)
    {
        $schoolYear = SchoolYear::findOrFail($id);
        
        $this->authorize('activate', $schoolYear);

        // Si el año que se va a desactivar tiene cursos sin cerrar, se avisa
        // y solo se continúa con confirmar: true. Al activar otro año, esos
        // cursos desaparecen de las pantallas de profesores y estudiantes.
        $actual = $this->schoolYearService->cursosAbiertosDelAnioActivo();
        if (($actual['anio_id'] ?? null) !== $schoolYear->id
            && $actual['cursos_abiertos'] > 0
            && !request()->boolean('confirmar')) {
            return $this->error(
                "El año {$actual['anio']} todavía tiene {$actual['cursos_abiertos']} curso(s) sin cerrar. "
                    . 'Si activas otro año, profesores y estudiantes dejarán de verlos.',
                409,
                [],
                array_merge(['requiere_confirmacion' => true], $actual)
            );
        }

        $schoolYear = $this->schoolYearService->activate($schoolYear);

        return $this->success(new SchoolYearResource($schoolYear), 'Año lectivo activado correctamente');
    }

    /**
     * Obtener el año lectivo activo actual
     */
    public function active()
    {
        // Ruta pública - no requiere authorize
        $activeYear = $this->schoolYearService->getActive();

        if (!$activeYear) {
            return $this->error('No hay año lectivo activo', 404);
        }

        return $this->success(new SchoolYearResource($activeYear));
    }

    /**
     * DELETE /school-years/{schoolYear}
     * Eliminar año lectivo (soft delete)
     */
    public function destroy(SchoolYear $schoolYear)
    {
        $this->authorize('delete', $schoolYear);

        // Verificar que no tenga secciones asociadas
        if ($schoolYear->sections()->count() > 0) {
            return $this->error('No se puede eliminar un año lectivo con secciones asociadas', 422);
        }

        $schoolYear->delete();

        return $this->success(null, 'Año lectivo eliminado correctamente');
    }
}
