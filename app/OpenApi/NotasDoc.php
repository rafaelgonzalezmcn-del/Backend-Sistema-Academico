<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Notas: parciales y parámetros.
 *
 * Este archivo solo contiene documentación Swagger (OpenAPI) escrita como
 * atributos de PHP 8 (#[OA\...]); no tiene código que se ejecute. Swagger
 * lo lee con "php artisan l5-swagger:generate" y lo muestra en
 * /api/documentation. Si cambias una ruta en routes/api.php, actualiza
 * también su bloque aquí.
 */
#[OA\Tag(name: 'Notas', description: 'Parciales, parámetros de evaluación y resumen de notas.')]
#[OA\Get(
    path: '/api/modulos/{moduloId}/parciales',
    operationId: 'indexParciales',
    summary: 'Parciales del curso',
    tags: ['Notas'],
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
#[OA\Post(
    path: '/api/parciales',
    operationId: 'storeParcial',
    summary: 'Crear parcial',
    description: 'Solo profesor.',
    tags: ['Notas'],
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['nombre', 'numero', 'modulo_id'], properties: [
            new OA\Property(property: 'nombre', type: 'string'),
            new OA\Property(property: 'numero', type: 'integer'),
            new OA\Property(property: 'modulo_id', type: 'integer'),
            new OA\Property(property: 'nota_maxima', type: 'integer'),
            new OA\Property(property: 'fecha_inicio', type: 'string', format: 'date'),
            new OA\Property(property: 'fecha_fin', type: 'string', format: 'date'),
    ])),
    responses: [
        new OA\Response(response: 201, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Put(
    path: '/api/parciales/{parcial}',
    operationId: 'updateParcial',
    summary: 'Actualizar parcial',
    description: 'Solo profesor.',
    tags: ['Notas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'parcial', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'nombre', type: 'string'),
            new OA\Property(property: 'nota_maxima', type: 'integer'),
            new OA\Property(property: 'fecha_inicio', type: 'string', format: 'date'),
            new OA\Property(property: 'fecha_fin', type: 'string', format: 'date'),
    ])),
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Get(
    path: '/api/parciales/{parcialId}/parametros',
    operationId: 'indexParametros',
    summary: 'Parámetros de un parcial',
    tags: ['Notas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'parcialId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Post(
    path: '/api/parciales/{parcialId}/parametros',
    operationId: 'storeParametro',
    summary: 'Crear parámetro de evaluación',
    description: 'Solo profesor. La suma de porcentajes de un parcial no puede pasar de 100.',
    tags: ['Notas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'parcialId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['nombre', 'parcial_id'], properties: [
            new OA\Property(property: 'nombre', type: 'string'),
            new OA\Property(property: 'tipo', type: 'string'),
            new OA\Property(property: 'parcial_id', type: 'integer'),
            new OA\Property(property: 'porcentaje', type: 'number'),
            new OA\Property(property: 'nota_maxima_default', type: 'integer'),
    ])),
    responses: [
        new OA\Response(response: 201, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Put(
    path: '/api/parametros/{parametro}',
    operationId: 'updateParametro',
    summary: 'Actualizar parámetro',
    description: 'Solo profesor.',
    tags: ['Notas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'parametro', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'nombre', type: 'string'),
            new OA\Property(property: 'porcentaje', type: 'number'),
            new OA\Property(property: 'nota_maxima_default', type: 'integer'),
            new OA\Property(property: 'activo', type: 'boolean'),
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
    path: '/api/parametros/{parametro}',
    operationId: 'destroyParametro',
    summary: 'Eliminar parámetro',
    description: 'Solo profesor.',
    tags: ['Notas'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'parametro', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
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
    path: '/api/modulos/{moduloId}/notas/resumen',
    operationId: 'resumenNotas',
    summary: 'Resumen de notas del curso',
    description: 'Profesor o admin.',
    tags: ['Notas'],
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
    path: '/api/modulos/{moduloId}/notas/mis-notas',
    operationId: 'misNotas',
    summary: 'Mis notas (estudiante)',
    tags: ['Notas'],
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
class NotasDoc
{
}
