<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Tareas.
 *
 * Este archivo solo contiene documentación Swagger (OpenAPI) escrita como
 * atributos de PHP 8 (#[OA\...]); no tiene código que se ejecute. Swagger
 * lo lee con "php artisan l5-swagger:generate" y lo muestra en
 * /api/documentation. Si cambias una ruta en routes/api.php, actualiza
 * también su bloque aquí.
 */
#[OA\Tag(name: 'Tareas', description: 'Tareas de un módulo. Crear y editar: solo el profesor del curso.')]
#[OA\Get(
    path: '/api/modulos/{moduloId}/tareas',
    operationId: 'indexTareas',
    summary: 'Tareas de un módulo',
    tags: ['Tareas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'moduloId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Get(
    path: '/api/tareas/{tarea}',
    operationId: 'showTarea',
    summary: 'Ver tarea',
    tags: ['Tareas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'tarea', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Post(
    path: '/api/tareas',
    operationId: 'storeTarea',
    summary: 'Crear tarea',
    description: 'El archivo adjunto es opcional (hasta 10 MB).',
    tags: ['Tareas'],
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(
        mediaType: 'multipart/form-data',
        schema: new OA\Schema(required: ['titulo', 'fecha_limite', 'modulo_id'], properties: [
            new OA\Property(property: 'titulo', type: 'string'),
            new OA\Property(property: 'descripcion', type: 'string'),
            new OA\Property(property: 'fecha_limite', type: 'string', format: 'date-time'),
            new OA\Property(property: 'modulo_id', type: 'integer'),
            new OA\Property(property: 'puntaje_maximo', type: 'integer'),
            new OA\Property(property: 'permite_entrega_tardia', type: 'boolean', description: 'Acepta entregas después de la fecha límite (quedan marcadas como tardías)'),
            new OA\Property(property: 'parcial_id', type: 'integer'),
            new OA\Property(property: 'parametro_id', type: 'integer'),
            new OA\Property(property: 'archivo', type: 'string', format: 'binary'),
        ])
    )),
    responses: [
        new OA\Response(response: 201, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Put(
    path: '/api/tareas/{tarea}',
    operationId: 'updateTarea',
    summary: 'Actualizar tarea',
    tags: ['Tareas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'tarea', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'titulo', type: 'string'),
            new OA\Property(property: 'descripcion', type: 'string'),
            new OA\Property(property: 'fecha_limite', type: 'string', format: 'date-time'),
            new OA\Property(property: 'puntaje_maximo', type: 'integer'),
            new OA\Property(property: 'permite_entrega_tardia', type: 'boolean'),
            new OA\Property(property: 'parcial_id', type: 'integer'),
            new OA\Property(property: 'parametro_id', type: 'integer'),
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
    path: '/api/tareas/{tarea}',
    operationId: 'destroyTarea',
    summary: 'Eliminar tarea',
    tags: ['Tareas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'tarea', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Get(
    path: '/api/tareas/{tarea}/descargar',
    operationId: 'downloadTarea',
    summary: 'Obtener enlace de descarga del archivo de la tarea',
    tags: ['Tareas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'tarea', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
class TareasDoc
{
}
