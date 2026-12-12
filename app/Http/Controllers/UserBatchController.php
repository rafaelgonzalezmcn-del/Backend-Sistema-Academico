<?php

namespace App\Http\Controllers;

use App\Http\Requests\BatchDeactivateRequest;
use App\Http\Requests\BatchAssignSectionRequest;
use App\Http\Requests\BatchPreviewRequest;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Support\Facades\Log;

/**
 * Operaciones masivas sobre usuarios: vista previa, asignar sección y desactivar (solo admin, máximo 200 por operación).
 *
 * Antes estos métodos estaban todos en UserController (más de 900 líneas).
 * Las rutas no cambiaron. Documentación Swagger: app/OpenApi/UsuariosDoc.php
 */
class UserBatchController extends Controller
{
    public function __construct(
        private UserService $userService
    ) {}

    /**
     * POST /admin/users/batch-preview
     * Vista previa de operación masiva antes de ejecutar.
     * F12-H3: Permite al admin ver qué pasará antes de confirmar.
     * F12-H9: Optimizado — usa whereIn en vez de loop.
     */
    public function batchPreview(BatchPreviewRequest $request)
    {
        $this->authorize('viewAny', User::class);


        // El límite de 200 usuarios lo valida el Form Request
        $userIds = array_unique($request->user_ids);

        // F12-H9: Optimización — cargar todos en una sola query
        $users = User::whereIn('id', $userIds)
            ->with(['role', 'section'])
            ->get()
            ->keyBy('id');

        $willUpdate = 0;
        $willFail = 0;
        $details = [];

        foreach ($userIds as $userId) {
            $user = $users->get($userId);
            if (!$user) {
                $willFail++;
                $details[] = ['user_id' => $userId, 'status' => 'error', 'reason' => 'Usuario no encontrado'];
                continue;
            }

            $userName = trim($user->first_name . ' ' . $user->last_name);

            if ($request->action === 'assign_section') {
                if (!$user->isStudent()) {
                    $willFail++;
                    $details[] = ['user_id' => $userId, 'user_name' => $userName, 'status' => 'error', 'reason' => 'No es estudiante'];
                } elseif ($user->section_id && !$request->boolean('force', false)) {
                    $willFail++;
                    $details[] = ['user_id' => $userId, 'user_name' => $userName, 'status' => 'conflict', 'reason' => 'Ya tiene sección asignada'];
                } else {
                    $willUpdate++;
                    $details[] = ['user_id' => $userId, 'user_name' => $userName, 'status' => 'ok'];
                }
            } elseif ($request->action === 'deactivate') {
                if ($userId == request()->user()?->id) {
                    $willFail++;
                    $details[] = ['user_id' => $userId, 'user_name' => 'Tú (admin actual)', 'status' => 'error', 'reason' => 'No puedes desactivarte a ti mismo'];
                } elseif (!$user->activo) {
                    $willFail++;
                    $details[] = ['user_id' => $userId, 'user_name' => $userName, 'status' => 'conflict', 'reason' => 'Ya está desactivado'];
                } else {
                    $willUpdate++;
                    $details[] = ['user_id' => $userId, 'user_name' => $userName, 'status' => 'ok'];
                }
            }
        }

        return $this->success([
                'will_update' => $willUpdate,
                'will_fail' => $willFail,
                'total' => count($userIds),
                'details' => $details,
            ]);
    }

    /**
     * PATCH /admin/users/batch-assign-section
     * Asignar sección a múltiples estudiantes en lote.
     * Solo accesible para admin.
     * F12-T2: Soft-fail — procesa todos, reporta errores individuales.
     */
    public function batchAssignSection(BatchAssignSectionRequest $request)
    {
        $this->authorize('viewAny', User::class);


        // F12-EX3: Evitar duplicados
        $userIds = array_unique($request->user_ids);

        // El límite de 200 usuarios lo valida el Form Request

        $sectionId = $request->section_id;
        $force = $request->boolean('force', false);

        $success = 0;
        $errors = [];

        // F12-H9: Optimización — cargar todos en una sola query
        $users = User::whereIn('id', $userIds)->with('role')->get()->keyBy('id');

        foreach ($userIds as $userId) {
            try {
                $user = $users->get($userId);

                // Validar que es estudiante
                if (!$user->isStudent()) {
                    $errors[] = [
                        'user_id' => $userId,
                        'user_name' => trim($user->first_name . ' ' . $user->last_name),
                        'reason' => 'El usuario no es un estudiante',
                    ];
                    continue;
                }

                // Si ya tiene sección y no es force
                if ($user->section_id && !$force) {
                    $errors[] = [
                        'user_id' => $userId,
                        'user_name' => trim($user->first_name . ' ' . $user->last_name),
                        'reason' => 'Ya tiene sección asignada',
                    ];
                    continue;
                }

                // Mismas reglas que la asignación individual: cupo, grado y año lectivo.
                // Antes se actualizaba directo y la asignación masiva ignoraba el cupo.
                $this->userService->assignSection($user, $sectionId, true);
                $success++;

            } catch (\Exception $e) {
                $user = User::find($userId);
                $errors[] = [
                    'user_id' => $userId,
                    'user_name' => $user ? trim($user->first_name . ' ' . $user->last_name) : 'Desconocido',
                    'reason' => \App\Support\MensajeError::seguro($e, 'Error interno al procesar este usuario.'),
                ];
            }
        }

        // F12-EX6: Logging masivo
        Log::info('Batch operation: assign_section', [
            'total_requested' => count($userIds),
            'success' => $success,
            'errors' => count($errors),
            'section_id' => $sectionId,
            'force' => $force,
            'performed_by' => request()->user()?->id,
        ]);

        return $this->success([
                'success' => $success,
                'errors' => $errors,
                'total' => count($userIds),
            ], "{$success} usuario(s) actualizados, " . count($errors) . " error(es)");
    }

    /**
     * PATCH /admin/users/batch-deactivate
     * Desactivar múltiples usuarios en lote.
     * Solo accesible para admin.
     * F12-T3: Soft-fail + protección del admin actual.
     */
    public function batchDeactivate(BatchDeactivateRequest $request)
    {
        $this->authorize('viewAny', User::class);


        // F12-EX3: Evitar duplicados
        $userIds = array_unique($request->user_ids);

        // El límite de 200 usuarios lo valida el Form Request

        $currentUserId = request()->user()?->id;

        $success = 0;
        $errors = [];

        // F12-H9: Optimización — cargar todos en una sola query
        $users = User::whereIn('id', $userIds)->get()->keyBy('id');

        foreach ($userIds as $userId) {
            try {
                // F12-EX3: No desactivar al admin actual
                if ($userId == $currentUserId) {
                    $errors[] = [
                        'user_id' => $userId,
                        'user_name' => 'Tú (admin actual)',
                        'reason' => 'No puedes desactivarte a ti mismo',
                    ];
                    continue;
                }

                $user = $users->get($userId);
                if (!$user) {
                    $errors[] = ['user_id' => $userId, 'user_name' => 'Desconocido', 'reason' => 'Usuario no encontrado'];
                    continue;
                }

                if (!$user->activo) {
                    $errors[] = [
                        'user_id' => $userId,
                        'user_name' => trim($user->first_name . ' ' . $user->last_name),
                        'reason' => 'Ya está desactivado',
                    ];
                    continue;
                }

                $this->userService->deactivate($user); // también cierra sus sesiones
                $success++;

            } catch (\Exception $e) {
                $user = $users->get($userId);
                $errors[] = [
                    'user_id' => $userId,
                    'user_name' => $user ? trim($user->first_name . ' ' . $user->last_name) : 'Desconocido',
                    'reason' => \App\Support\MensajeError::seguro($e, 'Error interno al procesar este usuario.'),
                ];
            }
        }

        // F12-EX6: Logging masivo
        Log::info('Batch operation: deactivate', [
            'total_requested' => count($userIds),
            'success' => $success,
            'errors' => count($errors),
            'performed_by' => request()->user()?->id,
        ]);

        return $this->success([
                'success' => $success,
                'errors' => $errors,
                'total' => count($userIds),
            ], "{$success} usuario(s) desactivados, " . count($errors) . " error(es)");
    }
}
