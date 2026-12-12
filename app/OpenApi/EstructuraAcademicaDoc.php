<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Estructura académica: años lectivos, grados, secciones y materias.
 *
 * Este archivo solo contiene documentación Swagger (OpenAPI) escrita como
 * atributos de PHP 8 (#[OA\...]); no tiene código que se ejecute. Swagger
 * lo lee con "php artisan l5-swagger:generate" y lo muestra en
 * /api/documentation. Si cambias una ruta en routes/api.php, actualiza
 * también su bloque aquí.
 */
#[OA\Tag(name: 'Estructura académica', description: 'Años lectivos, grados, secciones y materias. Consultar: cualquier usuario con sesión. Crear, editar y eliminar: solo admin.')]
#[OA\Get(
    path: '/api/school-years',
    operationId: 'indexSchoolYears',
    summary: 'Listar años lectivos',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
    ]
)]
#[OA\Get(
    path: '/api/school-years/active',
    operationId: 'activeSchoolYear',
    summary: 'Año lectivo activo',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Post(
    path: '/api/school-years',
    operationId: 'storeSchoolYear',
    summary: 'Crear año lectivo',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['name'], properties: [
            new OA\Property(property: 'name', type: 'string', description: 'Ejemplo: 2026-2027'),
            new OA\Property(property: 'start_date', type: 'string', format: 'date'),
            new OA\Property(property: 'end_date', type: 'string', format: 'date', description: 'Debe ser posterior a start_date'),
            new OA\Property(property: 'active', type: 'boolean'),
            new OA\Property(property: 'grade_order', type: 'integer'),
    ])),
    responses: [
        new OA\Response(response: 201, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Put(
    path: '/api/school-years/{schoolYear}',
    operationId: 'updateSchoolYear',
    summary: 'Actualizar año lectivo',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'schoolYear', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'name', type: 'string'),
            new OA\Property(property: 'start_date', type: 'string', format: 'date'),
            new OA\Property(property: 'end_date', type: 'string', format: 'date'),
            new OA\Property(property: 'active', type: 'boolean'),
            new OA\Property(property: 'grade_order', type: 'integer'),
    ])),
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Put(
    path: '/api/school-years/{id}/activate',
    operationId: 'activateSchoolYear',
    summary: 'Activar año lectivo',
    description: 'Desactiva el año que estaba activo.',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Delete(
    path: '/api/school-years/{schoolYear}',
    operationId: 'destroySchoolYear',
    summary: 'Eliminar año lectivo',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'schoolYear', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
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
    path: '/api/grades',
    operationId: 'indexGrades',
    summary: 'Listar grados',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
    ]
)]
#[OA\Post(
    path: '/api/grades',
    operationId: 'storeGrade',
    summary: 'Crear grado',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['name'], properties: [
            new OA\Property(property: 'name', type: 'string'),
            new OA\Property(property: 'order', type: 'integer'),
    ])),
    responses: [
        new OA\Response(response: 201, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Get(
    path: '/api/sections',
    operationId: 'indexSections',
    summary: 'Listar secciones',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'school_year_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'grade_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
    ]
)]
#[OA\Get(
    path: '/api/sections/{section}',
    operationId: 'showSection',
    summary: 'Ver sección con sus estudiantes',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'section', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Post(
    path: '/api/sections',
    operationId: 'storeSection',
    summary: 'Crear sección',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['grade_id', 'school_year_id', 'name'], properties: [
            new OA\Property(property: 'grade_id', type: 'integer'),
            new OA\Property(property: 'school_year_id', type: 'integer'),
            new OA\Property(property: 'name', type: 'string', description: 'Ejemplo: A'),
            new OA\Property(property: 'max_capacity', type: 'integer'),
    ])),
    responses: [
        new OA\Response(response: 201, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Put(
    path: '/api/sections/{section}',
    operationId: 'updateSection',
    summary: 'Actualizar sección',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'section', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'grade_id', type: 'integer'),
            new OA\Property(property: 'school_year_id', type: 'integer'),
            new OA\Property(property: 'name', type: 'string'),
            new OA\Property(property: 'max_capacity', type: 'integer'),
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
    path: '/api/sections/{section}',
    operationId: 'destroySection',
    summary: 'Eliminar sección',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'section', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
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
    path: '/api/subjects',
    operationId: 'indexSubjects',
    summary: 'Listar materias',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
    ]
)]
#[OA\Post(
    path: '/api/subjects',
    operationId: 'storeSubject',
    summary: 'Crear materia',
    tags: ['Estructura académica'],
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['name'], properties: [
            new OA\Property(property: 'name', type: 'string'),
    ])),
    responses: [
        new OA\Response(response: 201, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
class EstructuraAcademicaDoc
{
}
