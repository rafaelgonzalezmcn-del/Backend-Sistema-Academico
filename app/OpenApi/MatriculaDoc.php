<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Matrícula, promoción e historial.
 *
 * Este archivo solo contiene documentación Swagger (OpenAPI) escrita como
 * atributos de PHP 8 (#[OA\...]); no tiene código que se ejecute. Swagger
 * lo lee con "php artisan l5-swagger:generate" y lo muestra en
 * /api/documentation. Si cambias una ruta en routes/api.php, actualiza
 * también su bloque aquí.
 */
#[OA\Tag(name: 'Matrícula y promoción', description: 'Matrícula de estudiantes y paso al siguiente grado. Solo admin.')]
#[OA\Post(
    path: '/api/admin/enrollments',
    operationId: 'enroll',
    summary: 'Matricular estudiante',
    description: 'Con student_id matricula a un estudiante existente; sin él crea el estudiante nuevo y lo matricula.',
    tags: ['Matrícula y promoción'],
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['section_id'], properties: [
            new OA\Property(property: 'student_id', type: 'integer', description: 'Solo para estudiantes existentes'),
            new OA\Property(property: 'section_id', type: 'integer'),
            new OA\Property(property: 'first_name', type: 'string', description: 'Solo para estudiantes nuevos'),
            new OA\Property(property: 'last_name', type: 'string'),
            new OA\Property(property: 'email', type: 'string', format: 'email'),
            new OA\Property(property: 'password', type: 'string'),
            new OA\Property(property: 'identification_number', type: 'string'),
            new OA\Property(property: 'phone', type: 'string'),
    ])),
    responses: [
        new OA\Response(response: 201, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Get(
    path: '/api/admin/enrollments/available-sections',
    operationId: 'availableSections',
    summary: 'Secciones con cupo',
    tags: ['Matrícula y promoción'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'school_year_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'grade_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
    ]
)]
#[OA\Get(
    path: '/api/admin/enrollments/check-student/{student}',
    operationId: 'checkStudentEnrollment',
    summary: 'Comprobar si un estudiante ya está matriculado',
    tags: ['Matrícula y promoción'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'student', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Get(
    path: '/api/admin/students/{student}/promotion-eligibility',
    operationId: 'promotionEligibility',
    summary: '¿Puede pasar de grado?',
    tags: ['Matrícula y promoción'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'student', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Post(
    path: '/api/admin/promotions/check-batch-eligibility',
    operationId: 'checkBatchEligibility',
    summary: 'Elegibilidad de varios estudiantes',
    tags: ['Matrícula y promoción'],
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['student_ids'], properties: [
            new OA\Property(property: 'student_ids', type: 'array', items: new OA\Items(type: 'integer')),
            new OA\Property(property: 'school_year_id', type: 'integer'),
    ])),
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Post(
    path: '/api/admin/students/{student}/promote',
    operationId: 'promoteStudent',
    summary: 'Promover o hacer repetir a un estudiante',
    tags: ['Matrícula y promoción'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'student', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['target_section_id', 'move_type'], properties: [
            new OA\Property(property: 'target_section_id', type: 'integer'),
            new OA\Property(property: 'move_type', type: 'string', description: 'promote o repeat'),
            new OA\Property(property: 'observations', type: 'string'),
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
    path: '/api/admin/sections/{section}/promote-all',
    operationId: 'promoteSection',
    summary: 'Promover una sección completa',
    tags: ['Matrícula y promoción'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'section', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['target_grade_id', 'move_type'], properties: [
            new OA\Property(property: 'target_grade_id', type: 'integer'),
            new OA\Property(property: 'move_type', type: 'string', description: 'promote o repeat'),
            new OA\Property(property: 'observations', type: 'string'),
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
    path: '/api/admin/students/{student}/academic-history',
    operationId: 'studentAcademicHistory',
    summary: 'Historial académico de un estudiante',
    tags: ['Matrícula y promoción'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'student', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
class MatriculaDoc
{
}
