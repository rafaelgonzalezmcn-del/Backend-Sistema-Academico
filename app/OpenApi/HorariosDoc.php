<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Horarios de clase.
 *
 * Este archivo solo contiene documentación Swagger (OpenAPI) escrita como
 * atributos de PHP 8 (#[OA\...]); no tiene código que se ejecute. Swagger
 * lo lee con "php artisan l5-swagger:generate" y lo muestra en
 * /api/documentation. Si cambias una ruta en routes/api.php, actualiza
 * también su bloque aquí.
 */
#[OA\Tag(name: 'Horarios', description: 'Horarios de clase. Cada horario (materia + sección) pertenece a un curso.')]
#[OA\Get(
    path: '/api/class-schedules',
    operationId: 'indexClassSchedules',
    summary: 'Listar horarios',
    description: 'Solo admin.',
    tags: ['Horarios'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'section_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'school_year_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Post(
    path: '/api/class-schedules',
    operationId: 'storeClassSchedule',
    summary: 'Crear horario',
    description: 'Solo admin. Valida que el profesor y la sección no tengan otra clase a la misma hora.',
    tags: ['Horarios'],
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['teacher_id', 'subject_id', 'section_id', 'day', 'start_time', 'end_time'], properties: [
            new OA\Property(property: 'teacher_id', type: 'integer'),
            new OA\Property(property: 'subject_id', type: 'integer'),
            new OA\Property(property: 'section_id', type: 'integer'),
            new OA\Property(property: 'day', type: 'string', description: 'Lunes a Viernes'),
            new OA\Property(property: 'start_time', type: 'string', example: '08:00'),
            new OA\Property(property: 'end_time', type: 'string', example: '08:00'),
    ])),
    responses: [
        new OA\Response(response: 201, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
    ]
)]
#[OA\Put(
    path: '/api/class-schedules/{class_schedule}',
    operationId: 'updateClassSchedule',
    summary: 'Actualizar horario',
    description: 'Solo admin.',
    tags: ['Horarios'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'class_schedule', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'teacher_id', type: 'integer'),
            new OA\Property(property: 'subject_id', type: 'integer'),
            new OA\Property(property: 'section_id', type: 'integer'),
            new OA\Property(property: 'day', type: 'string'),
            new OA\Property(property: 'start_time', type: 'string', example: '08:00'),
            new OA\Property(property: 'end_time', type: 'string', example: '08:00'),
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
    path: '/api/class-schedules/{class_schedule}',
    operationId: 'destroyClassSchedule',
    summary: 'Eliminar horario',
    description: 'Solo admin.',
    tags: ['Horarios'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'class_schedule', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Get(
    path: '/api/my-schedule',
    operationId: 'mySchedule',
    summary: 'Mi horario',
    description: 'Horario del profesor o estudiante que inició sesión.',
    tags: ['Horarios'],
    security: [['bearerAuth' => []]],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
    ]
)]
#[OA\Get(
    path: '/api/sections/{id}/schedule',
    operationId: 'sectionSchedule',
    summary: 'Horario de una sección',
    tags: ['Horarios'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'school_year_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Get(
    path: '/api/teachers/{id}/schedule',
    operationId: 'teacherSchedule',
    summary: 'Horario de un profesor',
    tags: ['Horarios'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'school_year_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
class HorariosDoc
{
}
