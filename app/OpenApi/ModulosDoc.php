<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Módulos y materiales.
 *
 * Este archivo solo contiene documentación Swagger (OpenAPI) escrita como
 * atributos de PHP 8 (#[OA\...]); no tiene código que se ejecute. Swagger
 * lo lee con "php artisan l5-swagger:generate" y lo muestra en
 * /api/documentation. Si cambias una ruta en routes/api.php, actualiza
 * también su bloque aquí.
 */
#[OA\Tag(name: 'Módulos', description: 'Módulos (semanas o unidades) de un curso y sus materiales. Crear y editar: solo el profesor del curso.')]
#[OA\Get(
    path: '/api/cursos/{curso}/modulos',
    operationId: 'indexModulosCurso',
    summary: 'Módulos de un curso',
    tags: ['Módulos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'curso', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Post(
    path: '/api/cursos/{curso}/modulos',
    operationId: 'storeModuloCurso',
    summary: 'Crear módulo en un curso',
    tags: ['Módulos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'curso', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['nombre'], properties: [
            new OA\Property(property: 'nombre', type: 'string'),
            new OA\Property(property: 'descripcion', type: 'string'),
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
    path: '/api/modulos/{modulo}',
    operationId: 'updateModulo',
    summary: 'Actualizar módulo',
    tags: ['Módulos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'modulo', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'nombre', type: 'string'),
            new OA\Property(property: 'descripcion', type: 'string'),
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
    path: '/api/modulos/{modulo}',
    operationId: 'destroyModulo',
    summary: 'Eliminar módulo',
    tags: ['Módulos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'modulo', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Post(
    path: '/api/modulos/{modulo}/materiales',
    operationId: 'uploadMaterial',
    summary: 'Subir material',
    description: 'PDF, ZIP, DOC o DOCX de hasta 8 MB.',
    tags: ['Módulos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'modulo', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(
        mediaType: 'multipart/form-data',
        schema: new OA\Schema(required: ['archivo'], properties: [
            new OA\Property(property: 'archivo', type: 'string', format: 'binary'),
            new OA\Property(property: 'nombre_personalizado', type: 'string'),
            new OA\Property(property: 'descripcion', type: 'string'),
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
#[OA\Get(
    path: '/api/materiales/{material}/descargar',
    operationId: 'downloadMaterial',
    summary: 'Obtener enlace de descarga del material',
    description: 'Devuelve una URL firmada y temporal.',
    tags: ['Módulos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'material', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Delete(
    path: '/api/materiales/{material}',
    operationId: 'destroyMaterial',
    summary: 'Eliminar material',
    tags: ['Módulos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'material', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
class ModulosDoc
{
}
