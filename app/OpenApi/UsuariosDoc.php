<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Usuarios: perfil propio, gestión (admin) y operaciones en lote.
 *
 * Este archivo solo contiene documentación Swagger (OpenAPI) escrita como
 * atributos de PHP 8 (#[OA\...]); no tiene código que se ejecute. Swagger
 * lo lee con "php artisan l5-swagger:generate" y lo muestra en
 * /api/documentation. Si cambias una ruta en routes/api.php, actualiza
 * también su bloque aquí.
 */
#[OA\Tag(name: 'Usuarios', description: 'Gestión de usuarios (admin) y perfil propio.')]
#[OA\Get(
    path: '/api/users',
    operationId: 'indexUsers',
    summary: 'Listar usuarios',
    description: 'Lista paginada de usuarios. Solo admin.',
    tags: ['Usuarios'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'page', in: 'query', required: false, description: 'Número de página', schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'per_page', in: 'query', required: false, description: 'Usuarios por página', schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'role', in: 'query', required: false, description: 'admin, profesor o estudiante', schema: new OA\Schema(type: 'string')),
        new OA\Parameter(name: 'count_only', in: 'query', required: false, description: 'Devolver solo el conteo', schema: new OA\Schema(type: 'boolean')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
    ]
)]
#[OA\Get(
    path: '/api/me',
    operationId: 'me',
    summary: 'Usuario actual',
    description: 'Datos del usuario que inició sesión, con su rol y sección.',
    tags: ['Usuarios'],
    security: [['bearerAuth' => []]],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
    ]
)]
#[OA\Post(
    path: '/api/users',
    operationId: 'storeUser',
    summary: 'Crear usuario',
    description: 'Solo admin.',
    tags: ['Usuarios'],
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['first_name', 'email', 'password', 'role_id'], properties: [
            new OA\Property(property: 'first_name', type: 'string'),
            new OA\Property(property: 'last_name', type: 'string'),
            new OA\Property(property: 'email', type: 'string', format: 'email'),
            new OA\Property(property: 'password', type: 'string', description: 'Mínimo 8 caracteres'),
            new OA\Property(property: 'identification_number', type: 'string', description: 'Cédula o pasaporte'),
            new OA\Property(property: 'phone', type: 'string'),
            new OA\Property(property: 'role_id', type: 'integer'),
            new OA\Property(property: 'section_id', type: 'integer'),
            new OA\Property(property: 'activo', type: 'boolean'),
    ])),
    responses: [
        new OA\Response(response: 201, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Get(
    path: '/api/users/{user}',
    operationId: 'showUser',
    summary: 'Ver usuario',
    description: 'El admin ve a cualquiera; el resto solo lo que su Policy permite.',
    tags: ['Usuarios'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Put(
    path: '/api/users/{user}',
    operationId: 'updateUser',
    summary: 'Actualizar usuario',
    description: 'Solo admin.',
    tags: ['Usuarios'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'first_name', type: 'string'),
            new OA\Property(property: 'last_name', type: 'string'),
            new OA\Property(property: 'email', type: 'string', format: 'email'),
            new OA\Property(property: 'identification_number', type: 'string'),
            new OA\Property(property: 'phone', type: 'string'),
            new OA\Property(property: 'role_id', type: 'integer'),
            new OA\Property(property: 'section_id', type: 'integer'),
            new OA\Property(property: 'activo', type: 'boolean'),
            new OA\Property(property: 'password', type: 'string'),
    ])),
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Delete(
    path: '/api/users/{user}',
    operationId: 'destroyUser',
    summary: 'Eliminar usuario',
    description: 'Solo admin.',
    tags: ['Usuarios'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Patch(
    path: '/api/admin/users/batch-assign-section',
    operationId: 'batchAssignSection',
    summary: 'Asignar sección en lote',
    description: 'Solo admin. Máximo 200 usuarios por operación.',
    tags: ['Usuarios'],
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['user_ids', 'section_id'], properties: [
            new OA\Property(property: 'user_ids', type: 'array', items: new OA\Items(type: 'integer')),
            new OA\Property(property: 'section_id', type: 'integer'),
            new OA\Property(property: 'force', type: 'boolean'),
    ])),
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Patch(
    path: '/api/admin/users/batch-deactivate',
    operationId: 'batchDeactivate',
    summary: 'Desactivar usuarios en lote',
    description: 'Solo admin. Máximo 200 usuarios por operación.',
    tags: ['Usuarios'],
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['user_ids'], properties: [
            new OA\Property(property: 'user_ids', type: 'array', items: new OA\Items(type: 'integer')),
    ])),
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Get(
    path: '/api/users/check-email',
    operationId: 'checkEmail',
    summary: 'Comprobar si un correo está libre',
    description: 'Solo admin. Se usa mientras se llena el formulario.',
    tags: ['Usuarios'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'email', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'email')),
        new OA\Parameter(name: 'exclude_user_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Get(
    path: '/api/users/check-identification',
    operationId: 'checkIdentification',
    summary: 'Comprobar si una cédula o pasaporte está libre',
    description: 'Solo admin. Ignora guiones y espacios.',
    tags: ['Usuarios'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'number', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        new OA\Parameter(name: 'exclude_user_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Get(
    path: '/api/roles',
    operationId: 'indexRoles',
    summary: 'Listar roles',
    description: 'Solo admin.',
    tags: ['Usuarios'],
    security: [['bearerAuth' => []]],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
    ]
)]
#[OA\Get(
    path: '/api/teachers',
    operationId: 'indexTeachers',
    summary: 'Listar profesores activos',
    description: 'Solo admin.',
    tags: ['Usuarios'],
    security: [['bearerAuth' => []]],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
    ]
)]
#[OA\Get(
    path: '/api/activity-logs',
    operationId: 'indexActivityLogs',
    summary: 'Listar registro de actividad',
    description: 'Solo admin.',
    tags: ['Usuarios'],
    security: [['bearerAuth' => []]],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
    ]
)]
class UsuariosDoc
{
}
