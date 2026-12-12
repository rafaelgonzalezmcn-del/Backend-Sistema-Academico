<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Perfil del usuario que inició sesión y fotos de perfil (selfie).
 *
 * Antes estos métodos estaban todos en UserController (más de 900 líneas).
 * Las rutas no cambiaron. Documentación Swagger: app/OpenApi/UsuariosDoc.php
 */
class ProfileController extends Controller
{
    public function __construct(
        private UserService $userService
    ) {}

    /**
     * PUT /profile
     * Actualizar perfil del usuario autenticado
     */
    public function updateProfile(UpdateProfileRequest $request)
    {
        $user = $request->user();

        // Verificar contraseña actual si se va a cambiar
        if ($request->wantsToChangePassword()) {
            if (!Hash::check($request->current_password, $user->password)) {
                return $this->error('La contraseña actual es incorrecta', 422);
            }
        }

        $tokenActual = $user->currentAccessToken();
        $tokenActualId = $tokenActual instanceof \Laravel\Sanctum\PersonalAccessToken ? $tokenActual->id : null;

        $user = $this->userService->updateProfile($user, $request->validated(), $tokenActualId);

        return $this->success(new UserResource($user), 'Perfil actualizado correctamente');
    }

    /**
     * POST /profile/selfie
     * Subir selfie (foto de perfil almacenada en BD)
     */
    public function uploadSelfie(Request $request)
    {
        $user = $request->user();
        $maxBytes = 2 * 1024 * 1024; // 2 MB

        // Se acepta base64 (JSON) o archivo multipart
        if ($request->filled('selfie_data')) {
            $base64 = (string) $request->input('selfie_data');
            // Permitir prefijo "data:image/png;base64,"
            if (str_contains($base64, ',')) {
                $base64 = substr($base64, strpos($base64, ',') + 1);
            }
            if (strlen($base64) > (int) ceil($maxBytes * 4 / 3) + 4) {
                return $this->error('La imagen no puede superar 2 MB', 422);
            }
            $imageData = base64_decode($base64, true); // modo estricto
            if ($imageData === false || $imageData === '') {
                return $this->error('Datos base64 inválidos', 422);
            }
        } elseif ($request->hasFile('selfie')) {
            $request->validate([
                'selfie' => 'required|image|mimes:jpeg,png|max:2048'
            ]);
            $imageData = file_get_contents($request->file('selfie')->getRealPath());
        } else {
            return $this->error('No se recibió ninguna imagen', 422);
        }

        if (strlen($imageData) > $maxBytes) {
            return $this->error('La imagen no puede superar 2 MB', 422);
        }

        // El tipo se detecta a partir del contenido real del archivo.
        // Nunca se usa el "mime_type" que envía el cliente: así nadie puede
        // guardar HTML/JS haciéndolo pasar por imagen (XSS almacenado).
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($imageData);
        if (!in_array($mimeType, self::SELFIE_MIMES, true) || @getimagesizefromstring($imageData) === false) {
            return $this->error('La selfie debe ser una imagen JPEG o PNG válida', 422);
        }

        try {
            // PostgreSQL bytea: se usa PDO directamente para enviar datos binarios
            $pdo = \Illuminate\Support\Facades\DB::connection()->getPdo();
            $stmt = $pdo->prepare('UPDATE users SET selfie = :selfie::bytea, selfie_mime = :mime WHERE id = :id');
            $stmt->bindValue(':selfie', $imageData, \PDO::PARAM_LOB);
            $stmt->bindValue(':mime', $mimeType);
            $stmt->bindValue(':id', $user->id, \PDO::PARAM_INT);
            $stmt->execute();
        } catch (\Exception $e) {
            Log::error('uploadSelfie - Error: ' . $e->getMessage());
            return $this->error('Error al guardar la selfie', 500);
        }

        return $this->success(null, 'Selfie actualizada correctamente');
    }

    /** Tipos de imagen permitidos para la selfie */
    private const SELFIE_MIMES = ['image/jpeg', 'image/png'];

    /**
     * Respuesta segura para devolver una selfie guardada en BD.
     */
    private function selfieResponse(User $user)
    {
        if (!$user->selfie) {
            return $this->error('No hay selfie disponible', 404);
        }

        // Los datos bytea de PostgreSQL pueden venir como resource
        $selfieData = $user->selfie;
        if (is_resource($selfieData)) {
            $selfieData = stream_get_contents($selfieData);
        }

        // Por si quedaron registros antiguos con un MIME no permitido
        $mime = in_array($user->selfie_mime, self::SELFIE_MIMES, true) ? $user->selfie_mime : 'image/jpeg';

        return response($selfieData)
            ->header('Content-Type', $mime)
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Content-Security-Policy', "default-src 'none'");
    }

    /**
     * GET /users/{user}/selfie
     * Obtener la selfie de cualquier usuario (para display en listas)
     * FASE 2: Verificación de acceso - solo usuarios con relación académica legítima
     */
    public function getUserSelfie(Request $request, User $user)
    {
        // Quién puede verla: UserPolicy::verSelfie
        $this->authorize('verSelfie', $user);
        
        return $this->selfieResponse($user);
    }

    /**
     * GET /profile/selfie
     * Obtener la selfie del usuario autenticado
     */
    public function getSelfie(Request $request)
    {
        return $this->selfieResponse($request->user());
    }

    /**
     * DELETE /profile/selfie
     * Eliminar la selfie del usuario autenticado
     */
    public function deleteSelfie(Request $request)
    {
        $user = $request->user();
        
        // Eliminar la selfie estableciendo los campos a null
        try {
            $pdo = \Illuminate\Support\Facades\DB::connection()->getPdo();
            $stmt = $pdo->prepare('UPDATE users SET selfie = NULL, selfie_mime = NULL WHERE id = ?');
            $stmt->execute([$user->id]);
            
            Log::info('deleteSelfie - Selfie deleted for user: ' . $user->id);
            
            return $this->success(null, 'Selfie eliminada correctamente');
        } catch (\Exception $e) {
            Log::error('deleteSelfie - Error: ' . $e->getMessage());
            return $this->error('Error al eliminar la selfie', 500);
        }
    }
}
