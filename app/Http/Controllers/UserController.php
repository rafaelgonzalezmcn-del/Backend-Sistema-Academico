<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Requests\AssignSectionRequest;
use App\Http\Resources\UserResource;
use App\Services\UserService;
use Illuminate\Http\Request;

/**
 * Usuarios: listado, conteo, crear, ver, editar, eliminar y asignar sección (solo admin, salvo ver).
 *
 * Antes estos métodos estaban todos en UserController (más de 900 líneas).
 * Las rutas no cambiaron. Documentación Swagger: app/OpenApi/UsuariosDoc.php
 */
class UserController extends Controller
{
    public function __construct(
        private UserService $userService
    ) {}

    public function index(Request $request)
    {
        // Para count_only, permitir cualquier usuario autenticado
        if ($request->has('count_only')) {
            $query = User::query();
            
            // Aplicar filtros
            if ($request->has('role')) {
                $query->whereHas('role', fn($q) => 
                    $q->where('name', $request->role)
                );
            }
            if ($request->has('activo')) {
                $query->where('activo', $request->boolean('activo'));
            }
            if ($request->has('school_year_id')) {
                $query->whereHas('section', fn($q) =>
                    $q->where('school_year_id', $request->school_year_id)
                );
            }
            if ($request->has('section_id')) {
                $query->where('section_id', $request->section_id);
            }
            
            return $this->success(['total' => $query->count()]);
        }

        // Para lista completa, requerir autorización
        $this->authorize('viewAny', User::class);
        
        $query = User::with(['role', 'section.grade', 'section.schoolYear']);

        // Filtrar por rol
        if ($request->has('role')) {
            $query->whereHas('role', fn($q) => 
                $q->where('name', $request->role)
            );
        }

        // Filtrar por estado activo
        if ($request->has('activo')) {
            $query->where('activo', $request->boolean('activo'));
        }

        // Filtrar por año lectivo
        if ($request->has('school_year_id')) {
            $query->whereHas('section', fn($q) =>
                $q->where('school_year_id', $request->school_year_id)
            );
        }

        // Filtrar por sección
        if ($request->has('section_id')) {
            $query->where('section_id', $request->section_id);
        }

        // Filtrar por grado (vía sección)
        if ($request->has('grade_id')) {
            $query->whereHas('section', fn($q) =>
                $q->where('grade_id', $request->grade_id)
            );
        }

        // Búsqueda por nombre, email o cédula
        if ($request->has('search') && !empty($request->search)) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'ILIKE', "%{$search}%")
                  ->orWhere('last_name', 'ILIKE', "%{$search}%")
                  ->orWhere('email', 'ILIKE', "%{$search}%")
                  ->orWhere('identification_number', 'ILIKE', "%{$search}%");
            });
        }

        // Filtrar estudiantes sin sección asignada
        if ($request->has('unassigned') && $request->boolean('unassigned')) {
            $query->whereHas('role', fn($q) => $q->where('name', 'estudiante'))
                  ->whereNull('section_id');
        }

        // Filtrar estudiantes elegibles para promoción
        if ($request->has('eligible') && $request->boolean('eligible')) {
            $activeYear = \App\Models\SchoolYear::where('active', true)->first();
            if ($activeYear) {
                $query->whereHas('studentCourses', function ($q) use ($activeYear) {
                    $q->where('school_year_id', $activeYear->id)
                      ->whereIn('status', ['aprobado', 'concluido']);
                })
                ->whereDoesntHave('studentCourses', function ($q) use ($activeYear) {
                    $q->where('school_year_id', $activeYear->id)
                      ->where('status', 'reprobado');
                });
            }
        }

        // 15 por página por defecto, máximo 100 (ver App\Support\Paginacion)
        $perPage = \App\Support\Paginacion::porPagina($request->query('per_page'));
        $users = $query->paginate($perPage);
        
        return $this->success(UserResource::collection($users)->resolve(), null, [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'total' => $users->total(),
                'per_page' => $users->perPage(),
            ]);
    }

    /**
     * GET /users/count
     * Contar usuarios (solo admin)
     */
    public function count(Request $request)
    {
        $this->authorize('viewAny', User::class);
        
        $query = User::query();

        // Aplicar los mismos filtros que en index
        if ($request->has('role')) {
            $query->whereHas('role', fn($q) => 
                $q->where('name', $request->role)
            );
        }

        if ($request->has('activo')) {
            $query->where('activo', $request->boolean('activo'));
        }

        if ($request->has('school_year_id')) {
            $query->whereHas('section', fn($q) =>
                $q->where('school_year_id', $request->school_year_id)
            );
        }

        if ($request->has('section_id')) {
            $query->where('section_id', $request->section_id);
        }

        return $this->success(['total' => $query->count()]);
    }

    /**
     * POST /users
     * Crear usuario
     */
    public function store(StoreUserRequest $request)
    {
        $this->authorize('create', User::class);
        
        $user = $this->userService->create($request->validated());

        return $this->created(new UserResource($user), 'Usuario creado correctamente');
    }

    /**
     * GET /users/{user}
     * Ver usuario
     */
    public function show(User $user)
    {
        $this->authorize('view', $user);
        
        return $this->success(new UserResource($user->load(['role', 'section'])));
    }

    /**
     * PUT /users/{user}
     * Actualizar usuario
     */
    public function update(UpdateUserRequest $request, User $user)
    {
        $this->authorize('update', $user);

        // Un admin no puede desactivarse a sí mismo (el sistema podría quedar sin admin)
        if ($user->id === $request->user()->id && $request->has('activo') && !$request->boolean('activo')) {
            return $this->error('No puedes desactivar tu propia cuenta', 422);
        }

        // Tampoco puede cambiarse su propio rol. Antes sí podía: si era el único
        // administrador activo, el sistema quedaba sin ningún admin y solo se
        // podía arreglar entrando directamente a la base de datos.
        // (Como quien edita siempre sigue siendo admin, con esta regla y la
        // anterior nunca se queda el sistema sin administrador.)
        if ($user->id === $request->user()->id
            && $request->filled('role_id')
            && (int) $request->input('role_id') !== (int) $user->role_id) {
            return $this->error('No puedes cambiar tu propio rol. Pide a otro administrador que lo haga.', 422);
        }

        $user = $this->userService->update($user, $request->validated());

        return $this->success(new UserResource($user), 'Usuario actualizado correctamente');
    }

    /**
     * DELETE /users/{user}
     * Desactivar usuario
     */
    public function destroy(User $user)
    {
        $this->authorize('delete', $user);
        
        $this->userService->deactivate($user);

        return $this->success(null, 'Usuario desactivado correctamente');
    }

    /**
     * PATCH /users/{user}/assign-section
     * Asignar sección a estudiante
     */
    public function assignSection(AssignSectionRequest $request, User $user)
    {
        $this->authorize('assignSection', $user);
        
        try {
            $user = $this->userService->assignSection(
                $user,
                $request->input('section_id'),
                $request->boolean('force')
            );

            return $this->success(new UserResource($user), 'Sección asignada correctamente');

        } catch (\Exception $e) {
            // Verificar si es la excepción especial con datos de la sección actual
            $message = \App\Support\MensajeError::seguro($e, 'No se pudo asignar la sección.');
            $data = @json_decode($message, true);
            
            if ($data && isset($data['current_section'])) {
                // Contexto del conflicto en "data" (formato de error estándar)
                return $this->error($data['message'], 409, [], [
                    'current_section' => $data['current_section'],
                ]);
            }
            
            return $this->error(\App\Support\MensajeError::seguro($e, 'No se pudo asignar la sección.'), 409);
        }
    }
}
