<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Services\AuthService;
use Illuminate\Http\Request;

/**
 * La documentación Swagger de este controlador está en app/OpenApi/AutenticacionDoc.php
 */
class AuthController extends Controller
{
    public function __construct(private AuthService $authService)
    {
    }

    public function login(LoginRequest $request)
    {
        try {
            $result = $this->authService->login($request->validated());

            return $this->success([
                'token' => $result['token'],
                'token_type' => 'Bearer',
                'user' => $result['user'],
            ], $result['message']);
        } catch (\Exception $e) {
            // Errores esperados del login (credenciales / cuenta desactivada)
            if (in_array($e->getCode(), [401, 403], true)) {
                return $this->error($e->getMessage(), $e->getCode());
            }

            // Cualquier otro error: se registra, pero no se muestra el detalle interno
            \Illuminate\Support\Facades\Log::error('Error en login: ' . $e->getMessage());
            return $this->error('Error al iniciar sesión', 500);
        }
    }

    public function logout(Request $request)
    {
        $this->authService->logout($request->user());

        return $this->success(null, 'Logout exitoso');
    }
}
