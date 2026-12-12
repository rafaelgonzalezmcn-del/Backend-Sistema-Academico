<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Entregas y calificación.
 *
 * Este archivo solo contiene documentación Swagger (OpenAPI) escrita como
 * atributos de PHP 8 (#[OA\...]); no tiene código que se ejecute. Swagger
 * lo lee con "php artisan l5-swagger:generate" y lo muestra en
 * /api/documentation. Si cambias una ruta en routes/api.php, actualiza
 * también su bloque aquí.
 */
#[OA\Tag(name: 'Entregas', description: 'Entregas de los estudiantes y su calificación.')]
#[OA\Get(
    path: '/api/entregas/{id}',
    operationId: 'indexEntregas',
    summary: 'Entregas de una tarea',
    description: 'El profesor y el admin ven todas; el estudiante solo la suya.',
    tags: ['Entregas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Id de la tarea', schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Get(
    path: '/api/entregas/{tarea}/mi-entrega',
    operationId: 'miEntrega',
    summary: 'Mi entrega (estudiante)',
    tags: ['Entregas'],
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
    path: '/api/entregas/{id}',
    operationId: 'storeEntrega',
    summary: 'Entregar tarea (estudiante)',
    description: 'Hasta 10 MB. Después de la fecha límite solo si la tarea permite entregas tardías.',
    tags: ['Entregas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Id de la tarea', schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(
        mediaType: 'multipart/form-data',
        schema: new OA\Schema(required: ['archivo'], properties: [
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
#[OA\Delete(
    path: '/api/entregas/{id}',
    operationId: 'destroyEntrega',
    summary: 'Borrar mi entrega (estudiante)',
    description: 'Solo antes de la fecha límite y si no está calificada.',
    tags: ['Entregas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Id de la entrega (no de la tarea)', schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Get(
    path: '/api/entregas/descargar/{entrega}',
    operationId: 'downloadEntrega',
    summary: 'Obtener enlace de descarga de una entrega',
    description: 'Profesor o admin.',
    tags: ['Entregas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'entrega', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Put(
    path: '/api/entregas/calificar/{entrega}',
    operationId: 'calificarEntrega',
    summary: 'Calificar entrega',
    description: 'Profesor o admin.',
    tags: ['Entregas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'entrega', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['nota'], properties: [
            new OA\Property(property: 'nota', type: 'number'),
            new OA\Property(property: 'observaciones', type: 'string'),
    ])),
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Post(
    path: '/api/calificar-estudiante',
    operationId: 'calificarDirecto',
    summary: 'Calificar sin entrega',
    description: 'Para tareas presenciales o estudiantes que no subieron archivo.',
    tags: ['Entregas'],
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['tarea_id', 'estudiante_id', 'nota'], properties: [
            new OA\Property(property: 'tarea_id', type: 'integer'),
            new OA\Property(property: 'estudiante_id', type: 'integer'),
            new OA\Property(property: 'nota', type: 'number'),
            new OA\Property(property: 'observaciones', type: 'string'),
    ])),
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
class EntregasDoc
{
}
