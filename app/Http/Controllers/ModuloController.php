<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Models\Modulo;
use App\Support\AccesoCurso;
use App\Models\Material;
use App\Models\Subject;
use App\Http\Requests\StoreModuloRequest;
use App\Http\Requests\UpdateModuloRequest;
use App\Http\Requests\StoreMaterialRequest;
use App\Http\Resources\ModuloResource;
use App\Http\Resources\MaterialResource;
use App\Services\ModuloService;
use App\Services\MaterialService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ModuloController extends Controller
{
    public function __construct(
        private ModuloService $moduloService,
        private MaterialService $materialService
    ) {}

    /**
     * Encuentra el curso (materia + sección) del usuario dentro de una materia.
     * Devuelve [curso, respuestaDeError]; solo uno de los dos tiene valor.
     */
    private function cursoPara(\App\Models\User $user, int $materiaId, ?int $sectionId): array
    {
        $curso = AccesoCurso::resolver($user, $materiaId, $sectionId);

        if ($curso) {
            return [$curso, null];
        }

        // Tiene acceso a la materia pero en varias secciones: debe decir cuál
        if (!$sectionId && $this->moduloService->canAccessMateria($user, $materiaId)) {
            return [null, response()->json([
                'message' => 'Esta materia se dicta en varias secciones. Indica la sección (section_id).',
            ], 422)];
        }

        return [null, response()->json(['message' => 'No tienes acceso a esta materia'], 403)];
    }

    /**
     * Listar módulos del curso del usuario en una materia
     * GET /materias/{materiaId}/modulos?section_id=
     * (ruta anterior; las pantallas nuevas usan GET /cursos/{curso}/modulos)
     */
    public function index(int $materiaId)
    {
        if (!Subject::whereKey($materiaId)->exists()) {
            return response()->json(['message' => 'Materia no encontrada'], 404);
        }

        $sectionId = request()->integer('section_id') ?: null;

        [$curso, $error] = $this->cursoPara(request()->user(), $materiaId, $sectionId);
        if ($error) {
            return $error;
        }

        return $this->respuestaModulos($curso);
    }

    /**
     * Listar módulos de un curso
     * GET /cursos/{curso}/modulos
     */
    public function indexCurso(Curso $curso)
    {
        if (!AccesoCurso::puedeVer(request()->user(), $curso)) {
            return response()->json(['message' => 'No tienes acceso a este curso'], 403);
        }

        return $this->respuestaModulos($curso);
    }

    /** Módulos del curso con los datos que necesita la pantalla del aula. */
    private function respuestaModulos(Curso $curso)
    {
        $user = request()->user();
        $curso->loadMissing('subject:id,name');
        $result = $this->moduloService->getByCurso($curso);

        // Secciones donde el profesor es titular de esta materia
        // (permite cambiar de paralelo desde el aula)
        $sections = [];
        if ($user->isTeacher()) {
            $sections = Curso::where('subject_id', $curso->subject_id)
                ->where('teacher_id', $user->id)
                ->with(['section:id,name,grade_id', 'section.grade:id,name'])
                ->get()
                // Un curso cuya sección fue eliminada no se ofrece (antes rompía el aula con error 500)
                ->filter(fn ($c) => $c->section !== null)
                ->map(fn ($c) => [
                    'id' => $c->section->id,
                    'name' => $c->section->name,
                    'grade' => $c->section->grade->name ?? null,
                    'curso_id' => $c->id,
                ])->values()->toArray();
        }

        return response()->json([
            'data' => ModuloResource::collection($result['data'])->resolve(),
            'meta' => [
                'materia' => [
                    'id' => $curso->subject->id,
                    'name' => $curso->subject->name,
                ],
                'curso' => [
                    'id' => $curso->id,
                    'section_id' => $curso->section_id,
                    'estado' => $curso->estado,
                ],
                'sections' => $sections,
            ],
        ]);
    }

    /**
     * Crear módulo en el curso del usuario dentro de una materia
     * POST /modulos   { materia_id, section_id?, nombre, descripcion? }
     */
    public function store(StoreModuloRequest $request)
    {
        $validated = $request->validated();

        [$curso, $error] = $this->cursoPara(
            $request->user(),
            (int) $validated['materia_id'],
            isset($validated['section_id']) ? (int) $validated['section_id'] : null
        );
        if ($error) {
            return $error;
        }

        return $this->crearEnCurso($request, $curso);
    }

    /**
     * Crear módulo en un curso
     * POST /cursos/{curso}/modulos   { nombre, descripcion? }
     */
    public function storeCurso(StoreModuloRequest $request, Curso $curso)
    {
        return $this->crearEnCurso($request, $curso);
    }

    private function crearEnCurso(StoreModuloRequest $request, Curso $curso)
    {
        if (!AccesoCurso::puedeModificar($request->user(), $curso)) {
            return response()->json(['message' => 'No tienes acceso a esta materia'], 403);
        }

        $validated = $request->validated();

        if ($this->moduloService->nombreRepetido($curso, $validated['nombre'])) {
            return response()->json([
                'message' => 'Ya existe un módulo con ese nombre en este curso',
                'errors' => ['nombre' => ['Ya existe un módulo con ese nombre en este curso']],
            ], 422);
        }

        $modulo = $this->moduloService->create($validated, $curso);

        return response()->json([
            'message' => 'Módulo creado correctamente',
            'data' => new ModuloResource($modulo)
        ], 201);
    }

    /**
     * Actualizar módulo
     * PUT /modulos/{modulo}
     */
    public function update(UpdateModuloRequest $request, Modulo $modulo)
    {
        if (!AccesoCurso::puedeModificarModulo($request->user(), $modulo)) {
            return response()->json(['message' => 'No tienes acceso a este módulo'], 403);
        }

        $validated = $request->validated();

        if (isset($validated['nombre']) && $modulo->curso
            && $this->moduloService->nombreRepetido($modulo->curso, $validated['nombre'], $modulo->id)) {
            return response()->json([
                'message' => 'Ya existe un módulo con ese nombre en este curso',
                'errors' => ['nombre' => ['Ya existe un módulo con ese nombre en este curso']],
            ], 422);
        }

        $modulo = $this->moduloService->update($modulo, $validated);

        return response()->json([
            'message' => 'Módulo actualizado correctamente',
            'data' => new ModuloResource($modulo)
        ]);
    }

    /**
     * Eliminar módulo
     * DELETE /modulos/{modulo}
     */
    public function destroy(Modulo $modulo)
    {
        if (!AccesoCurso::puedeModificarModulo(request()->user(), $modulo)) {
            return response()->json(['message' => 'No tienes acceso a este módulo'], 403);
        }

        $tieneTareas = DB::table('tareas')
            ->where('modulo_id', $modulo->id)
            ->exists();

        if ($tieneTareas) {
            return response()->json([
                'message' => 'No puedes eliminar el módulo porque tiene tareas asociadas. Elimina las tareas primero.'
            ], 409);
        }

        $this->moduloService->delete($modulo);

        return response()->json(['message' => 'Módulo eliminado correctamente']);
    }

    /**
     * Subir material a un módulo
     * POST /modulos/{modulo}/materiales
     */
    public function uploadMaterial(StoreMaterialRequest $request, Modulo $modulo)
    {
        // El rol se verifica en la ruta; aquí, que sea el profesor de ESE curso
        // y que el curso esté abierto. Va fuera del try para que el aviso de
        // "curso cerrado" (409) no se convierta en un error 500.
        $user = request()->user();
        if (!AccesoCurso::puedeModificarModulo($user, $modulo)) {
            return response()->json(['message' => 'No tienes acceso a esta materia'], 403);
        }

        try {
            $validated = $request->validated();

            $material = $this->materialService->upload($modulo, $user, $validated);

            return response()->json([
                'message' => 'Material subido correctamente',
                'data' => new MaterialResource($material->load('usuario'))
            ], 201);

        } catch (\Exception $e) {
            Log::error('Error en uploadMaterial: ' . $e->getMessage());
            return response()->json(['message' => 'Error al subir el material'], 500);
        }
    }

    /**
     * Eliminar material
     * DELETE /materiales/{material}
     */
    public function destroyMaterial(Material $material)
    {
        // Solo admin o el profesor que dicta la materia del material
        $this->authorize('delete', $material);

        try {
            $this->materialService->delete($material);

            return response()->json(['message' => 'Material eliminado correctamente']);

        } catch (\Exception $e) {
            Log::error('Error en destroyMaterial: ' . $e->getMessage());
            return response()->json(['message' => 'Error al eliminar el material'], 500);
        }
    }

    /**
     * Descargar material
     * GET /materiales/{material}/descargar
     */
    public function downloadMaterial(Material $material)
    {
        try {
            // Authorization via Policy - cualquier usuario autenticado con acceso
            $this->authorize('view', $material);

            $result = $this->materialService->getDownloadInfo($material);

            if (!$result['success']) {
                return response()->json(['message' => $result['message']], 404);
            }

            return $this->success([
                'download_url' => $result['download_url'],
                'filename' => $result['filename'],
            ]);

        } catch (\Exception $e) {
            Log::error('Error en downloadMaterial: ' . $e->getMessage());
            return response()->json(['message' => 'Error al descargar el material'], 500);
        }
    }
}
