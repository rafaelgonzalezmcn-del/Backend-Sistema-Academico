<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class UserService
{
    /**
     * Crear usuario
     * F9-H3: Normaliza datos antes de guardar.
     */
    public function create(array $data): User
    {
        // F14: Validar cupo si se asigna sección al crear
        if (isset($data['section_id']) && $data['section_id']) {
            $section = \App\Models\Section::find($data['section_id']);
            if ($section && !$section->hasAvailableSpace()) {
                $enrolled = $section->getEnrolledCount();
                throw new \App\Exceptions\ReglaNegocioException(
                    "La sección '{$section->name}' ha alcanzado su capacidad máxima ({$enrolled}/{$section->max_capacity} estudiantes)"
                );
            }
        }

        $user = User::create([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'] ?? null,
            'email' => isset($data['email']) ? strtolower(trim($data['email'])) : null,
            'password' => Hash::make($data['password']),
            'identification_number' => isset($data['identification_number'])
                ? strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $data['identification_number']))
                : null,
            'phone' => $data['phone'] ?? null,
            'role_id' => $data['role_id'],
            'section_id' => $data['section_id'] ?? null,
            'activo' => true
        ]);

        Log::info('Usuario creado', ['user_id' => $user->id]);

        return $user->load(['role', 'section']);
    }

    /**
     * Actualizar usuario
     * F9-H3: Normaliza datos antes de guardar.
     */
    public function update(User $user, array $data): User
    {
        $updateData = [
            'first_name' => $data['first_name'] ?? $user->first_name,
            'last_name' => $data['last_name'] ?? $user->last_name,
            'email' => isset($data['email']) ? strtolower(trim($data['email'])) : $user->email,
            'identification_number' => isset($data['identification_number'])
                ? strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $data['identification_number']))
                : $user->identification_number,
            'phone' => $data['phone'] ?? $user->phone,
            'role_id' => $data['role_id'] ?? $user->role_id,
            'section_id' => $data['section_id'] ?? $user->section_id,
            'activo' => $data['activo'] ?? $user->activo,
        ];

        // Si se proporciona nueva contraseña
        $cambioPassword = isset($data['password']) && $data['password'];
        if ($cambioPassword) {
            $updateData['password'] = Hash::make($data['password']);
        }

        $user->update($updateData);

        // Si el admin cambió la contraseña o desactivó la cuenta, se cierran
        // todas las sesiones abiertas de ese usuario
        if ($cambioPassword || !$user->activo) {
            $this->cerrarSesiones($user);
        }

        Log::info('Usuario actualizado', ['user_id' => $user->id]);

        return $user->load(['role', 'section']);
    }

    /**
     * Desactivar usuario
     */
    public function deactivate(User $user): void
    {
        $user->update(['activo' => false]);
        $this->cerrarSesiones($user);

        Log::info('Usuario desactivado', ['user_id' => $user->id]);
    }

    /**
     * Revoca los tokens de acceso del usuario (cierra sus sesiones).
     * Con $exceptoTokenId se conserva la sesión actual (ej.: quien cambia
     * su propia contraseña sigue conectado en este dispositivo).
     */
    public function cerrarSesiones(User $user, ?int $exceptoTokenId = null): void
    {
        $user->tokens()
            ->when($exceptoTokenId, fn ($q) => $q->where('id', '!=', $exceptoTokenId))
            ->delete();
    }

    /**
     * Asignar sección a estudiante
     * Verifica cupo disponible antes de asignar.
     *
     * @throws \Exception si la sección está llena
     */
    public function assignSection(User $user, int $sectionId, bool $force = false): User
    {
        if (!$user->isStudent()) {
            throw new \Exception('Solo los estudiantes pueden tener secciones asignadas');
        }

        // Cargar sección con info de capacidad
        $section = \App\Models\Section::find($sectionId);
        if (!$section) {
            throw new \Exception('La sección seleccionada no existe');
        }

        // Verificar cupo disponible. Siempre: antes "force" también saltaba
        // este control y una sección de 1 cupo terminaba con 2 estudiantes.
        // (Si el estudiante ya está en esa sección no ocupa un cupo nuevo.)
        if ($user->section_id != $sectionId && !$section->hasAvailableSpace()) {
            $enrolled = $section->getEnrolledCount();
            throw new \Exception(
                "La sección '{$section->name}' ha alcanzado su capacidad máxima ({$enrolled}/{$section->max_capacity} estudiantes)"
            );
        }

        // Un cambio de sección no puede cambiar el grado ni el año lectivo:
        // eso es una promoción y debe pasar por sus reglas (materias aprobadas).
        // Si la sección actual ya no existe (fue eliminada) sí se permite reubicar.
        $actual = $user->section_id ? \App\Models\Section::find($user->section_id) : null;
        if ($actual && $actual->id != $section->id) {
            if ($actual->school_year_id != $section->school_year_id) {
                throw new \Exception('No se puede cambiar de año lectivo con un cambio de sección. Para eso use el módulo de Promociones.');
            }
            if ($actual->grade_id != $section->grade_id) {
                throw new \Exception('No se puede cambiar de grado con un cambio de sección. Para pasar a otro grado use el módulo de Promociones.');
            }
        }

        // Verificar si ya tiene una sección asignada
        if ($user->section_id && $user->section_id != $sectionId && !$force) {
            $user->load(['section', 'section.grade']);
            $currentSection = $user->section;
            $gradeName = $currentSection?->grade?->name ?? 'Sin grado';
            
            // Lanzar excepción para que el controlador maneje la respuesta
            throw new \Exception(json_encode([
                'message' => 'El estudiante ya está matriculado en una sección.',
                'current_section' => [
                    'id' => $currentSection->id ?? null,
                    'name' => $currentSection->name ?? '',
                    'grade' => $gradeName
                ]
            ]));
        }

        $user->update(['section_id' => $sectionId]);

        \Illuminate\Support\Facades\Log::info('Sección asignada', ['user_id' => $user->id, 'section_id' => $sectionId]);

        return $user->load(['role', 'section']);
    }

    /**
     * Actualizar perfil del usuario autenticado
     */
    public function updateProfile(User $user, array $data, ?int $tokenActualId = null): User
    {
        $updateData = [
            'first_name' => $data['first_name'] ?? $user->first_name,
            'last_name' => $data['last_name'] ?? $user->last_name,
            'email' => $data['email'] ?? $user->email,
            'phone' => $data['phone'] ?? $user->phone,
        ];

        // Cambiar contraseña si se proporciona
        $cambioPassword = isset($data['new_password']) && $data['new_password'];
        if ($cambioPassword) {
            $updateData['password'] = Hash::make($data['new_password']);
        }

        $user->update($updateData);

        // Al cambiar la contraseña se cierran las demás sesiones (otros
        // dispositivos); la sesión actual se mantiene
        if ($cambioPassword) {
            $this->cerrarSesiones($user, $tokenActualId);
        }

        Log::info('Perfil actualizado', ['user_id' => $user->id]);

        return $user->load(['role', 'section']);
    }
}
