<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckAvailabilityRequest;
use App\Http\Requests\CheckEmailRequest;
use App\Http\Requests\CheckIdentificationRequest;
use App\Models\User;

/**
 * Validaciones en tiempo real de los formularios de usuario: ¿el correo o la cédula ya están en uso? (solo admin)
 *
 * Antes estos métodos estaban todos en UserController (más de 900 líneas).
 * Las rutas no cambiaron. Documentación Swagger: app/OpenApi/UsuariosDoc.php
 */
class UserAvailabilityController extends Controller
{
    /**
     * GET /users/check-identification
     * Verificar si una cédula ya existe (validación en tiempo real).
     * Normaliza la cédula (solo dígitos) antes de consultar.
     * Solo accesible para admin.
     */
    public function checkIdentification(CheckIdentificationRequest $request)
    {
        $this->authorize('viewAny', User::class);

        // F9-EX1: Normalizar igual que al guardar (sin guiones ni espacios, en mayúsculas;
        // así también funciona con pasaportes)
        $number = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $request->number));

        if (empty($number)) {
            return $this->error('El número de identificación no contiene caracteres válidos', 422);
        }

        // F9-EX3: Si viene exclude_user_id y la cédula pertenece a ese usuario, está "disponible"
        if ($request->has('exclude_user_id')) {
            $currentUser = User::find($request->exclude_user_id);
            if ($currentUser && strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $currentUser->identification_number ?? '')) === $number) {
                return $this->success(['available' => true, 'user' => null]);
            }
        }

        $user = User::where('identification_number', $number)->first();

        if ($user) {
            return $this->success([
                'available' => false,
                'user' => [
                    'id' => $user->id,
                    'name' => trim($user->first_name . ' ' . $user->last_name),
                    'role' => $user->role?->name,
                ],
            ]);
        }

        return $this->success(['available' => true, 'user' => null]);
    }

    /**
     * GET /users/check-email
     * Verificar si un email ya existe (validación en tiempo real).
     * Normaliza el email (lowercase, trim) antes de consultar.
     * Solo accesible para admin.
     */
    public function checkEmail(CheckEmailRequest $request)
    {
        $this->authorize('viewAny', User::class);

        // F9-EX7: Normalizar email
        $email = strtolower(trim($request->email));

        // F9-EX3: Si viene exclude_user_id y el email pertenece a ese usuario, está "disponible"
        if ($request->has('exclude_user_id')) {
            $currentUser = User::find($request->exclude_user_id);
            if ($currentUser && strtolower(trim($currentUser->email ?? '')) === $email) {
                return $this->success(['available' => true, 'user' => null]);
            }
        }

        $user = User::where('email', $email)->first();

        if ($user) {
            return $this->success([
                'available' => false,
                'user' => [
                    'id' => $user->id,
                    'name' => trim($user->first_name . ' ' . $user->last_name),
                    'role' => $user->role?->name,
                ],
            ]);
        }

        return $this->success(['available' => true, 'user' => null]);
    }

    /**
     * GET /users/check-availability
     * Endpoint unificado de validación en tiempo real (F9-H2).
     * Acepta field=email o field=identification_number.
     * Mantiene compatibilidad con los endpoints individuales.
     */
    public function checkAvailability(CheckAvailabilityRequest $request)
    {
        $this->authorize('viewAny', User::class);

        $field = $request->field;
        $value = $request->value;

        // Normalizar según campo
        if ($field === 'email') {
            $value = strtolower(trim($value));
        } elseif ($field === 'identification_number') {
            $value = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $value));
            if (empty($value)) {
                return $this->error('El valor no contiene caracteres válidos', 422);
            }
        }

        // Protección edición: si el valor pertenece al usuario actual, está "disponible"
        if ($request->has('exclude_user_id')) {
            $currentUser = User::find($request->exclude_user_id);
            if ($currentUser) {
                $currentValue = $field === 'email'
                    ? strtolower(trim($currentUser->email ?? ''))
                    : strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $currentUser->identification_number ?? ''));
                if ($currentValue === $value) {
                    return $this->success(['available' => true, 'user' => null]);
                }
            }
        }

        $user = User::where($field, $value)->first();

        if ($user) {
            return $this->success([
                'available' => false,
                'user' => [
                    'id' => $user->id,
                    'name' => trim($user->first_name . ' ' . $user->last_name),
                    'role' => $user->role?->name,
                ],
            ]);
        }

        return $this->success(['available' => true, 'user' => null]);
    }
}
