<?php

namespace App\Http\Controllers;

use App\Models\Tarea;
use App\Models\Modulo;
use App\Http\Requests\StoreTareaRequest;
use App\Http\Requests\UpdateTareaRequest;
use App\Http\Resources\TareaResource;
use App\Services\TareaService;
use Illuminate\Http\Request;

class TareaController extends Controller
{
    public function __construct(private TareaService $tareaService) {}

    /**
     * Obtener tareas de un módulo
     */
    public function index($moduloId)
    {
        $modulo = Modulo::findOrFail($moduloId);
        // Solo admin, el profesor de la materia o estudiantes inscritos
        $this->authorize('view', $modulo);

        $user = request()->user();
        $esEstudiante = $user?->role?->name === 'estudiante';

        $tareas = $this->tareaService->getByModulo($moduloId, $esEstudiante ? $user->id : null);

        return $this->success(TareaResource::collection(collect($tareas))->resolve());
    }

    /**
     * Obtener tareas de un parámetro
     */
    public function tareasPorParametro($parametroId)
    {
        $parametro = \App\Models\Parametro::with('parcial.modulo')->findOrFail($parametroId);
        $this->authorize('view', $parametro->parcial->modulo);

        $tareas = $this->tareaService->getByParametro((int) $parametroId);
        return $this->success(TareaResource::collection(collect($tareas))->resolve());
    }

    /**
     * Crear tarea
     */
    public function store(StoreTareaRequest $request)
    {
        $this->authorize('create', Tarea::class);
        
        $modulo = Modulo::findOrFail($request->validated('modulo_id'));
        $this->authorize('gestionar', $modulo); // admin o profesor de ESE curso


        $tarea = $this->tareaService->create($request->validated(), $request);

        return $this->created(new TareaResource($tarea), 'Tarea creada correctamente');
    }

    /**
     * Actualizar tarea
     */
    public function update(UpdateTareaRequest $request, Tarea $tarea)
    {
        $this->authorize('update', $tarea);

        $tarea = $this->tareaService->update($tarea, $request->validated(), $request);

        return $this->success(new TareaResource($tarea), 'Tarea actualizada correctamente');
    }

    /**
     * Eliminar tarea
     */
    public function destroy(Tarea $tarea)
    {
        $this->authorize('delete', $tarea);
        $this->tareaService->delete($tarea);

        return $this->success(null, 'Tarea eliminada correctamente');
    }

    /**
     * Mostrar tarea específica
     */
    public function show(Tarea $tarea)
    {
        $this->authorize('view', $tarea);
        $tarea->estado = $tarea->getEstado();

        return $this->success(new TareaResource($tarea));
    }

    /**
     * Descargar archivo de tarea
     */
    public function downloadArchivo(Tarea $tarea)
    {
        $this->authorize('view', $tarea);

        if (!$this->tareaService->archivoExiste($tarea->archivo_ruta)) {
            return $this->error('Archivo no encontrado', 404);
        }

        return $this->success($this->tareaService->getDownloadUrl($tarea));
    }
}
