<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Autenticación: inicio y cierre de sesión.
 *
 * Este archivo solo contiene documentación Swagger (OpenAPI) escrita como
 * atributos de PHP 8 (#[OA\...]); no tiene código que se ejecute. Antes estas
 * anotaciones estaban como comentarios dentro de AuthController.
 */
#[OA\Tag(name: 'Autenticación', description: 'Inicio y cierre de sesión con token de Sanctum.')]
#[OA\Post(
    path: '/api/login',
    operationId: 'login',
    summary: 'Iniciar sesión',
    description: 'Autentica al usuario y devuelve un token de acceso. Límite: 5 intentos por minuto por correo e IP.',
    tags: ['Autenticación'],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
        required: ['email', 'password'],
        properties: [
            new OA\Property(property: 'email', type: 'string', format: 'email', example: 'admin@admin.com'),
            new OA\Property(property: 'password', type: 'string', example: '********'),
        ]
    )),
    responses: [
        new OA\Response(response: 200, description: 'Login exitoso', content: new OA\JsonContent(properties: [
            new OA\Property(property: 'message', type: 'string', example: 'Login exitoso'),
            new OA\Property(property: 'data', type: 'object', properties: [
                new OA\Property(property: 'token', type: 'string', example: '1|AbCdEf...'),
                new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
                new OA\Property(property: 'user', ref: '#/components/schemas/User'),
            ]),
        ])),
        new OA\Response(response: 401, description: 'Credenciales inválidas', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        new OA\Response(response: 403, description: 'Cuenta desactivada', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
        new OA\Response(response: 429, ref: '#/components/responses/DemasiadasPeticiones'),
    ]
)]
#[OA\Post(
    path: '/api/logout',
    operationId: 'logout',
    summary: 'Cerrar sesión',
    description: 'Invalida el token del usuario actual.',
    tags: ['Autenticación'],
    security: [['bearerAuth' => []]],
    responses: [
        new OA\Response(response: 200, description: 'Logout exitoso'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 429, ref: '#/components/responses/DemasiadasPeticiones'),
    ]
)]
class AutenticacionDoc
{
}
