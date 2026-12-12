<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Cursos: datos, cierre, reapertura y acta.
 *
 * Este archivo solo contiene documentación Swagger (OpenAPI) escrita como
 * atributos de PHP 8 (#[OA\...]); no tiene código que se ejecute. Swagger
 * lo lee con "php artisan l5-swagger:generate" y lo muestra en
 * /api/documentation. Si cambias una ruta en routes/api.php, actualiza
 * también su bloque aquí.
 */
#[OA\Tag(name: 'Cursos', description: 'Un curso es una materia dictada en una sección durante un año lectivo. Agrupa módulos, tareas y notas.')]
#[OA\Get(
    path: '/api/my-subjects',
    operationId: 'mySubjects',
    summary: 'Mis cursos (profesor)',
    tags: ['Cursos'],
    security: [['bearerAuth' => []]],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
    ]
)]
#[OA\Get(
    path: '/api/my-subjects-student',
    operationId: 'mySubjectsStudent',
    summary: 'Mis materias (estudiante)',
    tags: ['Cursos'],
    security: [['bearerAuth' => []]],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
    ]
)]
#[OA\Get(
    path: '/api/cursos/{curso}',
    operationId: 'showCurso',
    summary: 'Ver curso',
    description: 'Solo el admin, el profesor titular o los estudiantes de la sección.',
    tags: ['Cursos'],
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
#[OA\Put(
    path: '/api/cursos/{curso}/profesor',
    operationId: 'cambiarProfesorCurso',
    summary: 'Cambiar profesor del curso',
    description: 'Solo admin.',
    tags: ['Cursos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'curso', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['teacher_id'], properties: [
            new OA\Property(property: 'teacher_id', type: 'integer'),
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
    path: '/api/cursos/{curso}/reabrir',
    operationId: 'reabrirCurso',
    summary: 'Reabrir curso cerrado',
    description: 'Solo admin. Queda registrado el motivo.',
    tags: ['Cursos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'curso', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['motivo'], properties: [
            new OA\Property(property: 'motivo', type: 'string', description: 'Entre 10 y 500 caracteres'),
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
    path: '/api/cursos/{curso}/participantes',
    operationId: 'participantesCurso',
    summary: 'Participantes del curso',
    description: 'El profesor y los estudiantes activos de la sección.',
    tags: ['Cursos'],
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
#[OA\Get(
    path: '/api/cursos/{curso}/estado',
    operationId: 'estadoCurso',
    summary: 'Estado del curso (abierto o cerrado)',
    tags: ['Cursos'],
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
    path: '/api/cursos/{curso}/cerrar',
    operationId: 'cerrarCurso',
    summary: 'Cerrar curso',
    description: 'Admin o profesor titular. Si quedan tareas abiertas o estudiantes sin notas responde 409 y pide confirmar.',
    tags: ['Cursos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'curso', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'observations', type: 'string'),
            new OA\Property(property: 'confirmar', type: 'boolean', description: 'Confirmar el cierre aunque falten notas'),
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
    path: '/api/cursos/{curso}/estudiantes/{student}/cerrar',
    operationId: 'cerrarCursoEstudiante',
    summary: 'Cerrar curso para un estudiante',
    description: 'Admin o profesor titular.',
    tags: ['Cursos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'curso', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'student', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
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
    path: '/api/cursos/{curso}/acta',
    operationId: 'actaCurso',
    summary: 'Descargar acta de calificaciones',
    description: 'Admin o profesor titular. Límite: 20 por minuto.',
    tags: ['Cursos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'curso', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'formato', in: 'query', required: false, description: 'pdf o xlsx', schema: new OA\Schema(type: 'string')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Archivo PDF o Excel'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
        new OA\Response(response: 429, ref: '#/components/responses/DemasiadasPeticiones'),
    ]
)]
#[OA\Get(
    path: '/api/subjects/{subject}/sections/{section}/status',
    operationId: 'courseStatus',
    summary: 'Estado del curso (ruta anterior)',
    tags: ['Cursos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'subject', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'section', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
    ]
)]
#[OA\Post(
    path: '/api/subjects/{subject}/sections/{section}/close',
    operationId: 'closeCourse',
    summary: 'Cerrar curso (ruta anterior)',
    description: 'Admin o profesor titular. Guarda las notas finales en el historial académico.',
    tags: ['Cursos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'subject', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'section', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
    ],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'observations', type: 'string'),
            new OA\Property(property: 'confirmar', type: 'boolean', description: 'Confirmar el cierre aunque falten notas'),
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
    path: '/api/subjects/{subject}/sections/{section}/acta',
    operationId: 'descargarActa',
    summary: 'Descargar acta (ruta anterior)',
    description: 'Admin o profesor titular. Límite: 20 por minuto.',
    tags: ['Cursos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'subject', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'section', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'formato', in: 'query', required: false, description: 'pdf o xlsx', schema: new OA\Schema(type: 'string')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Archivo PDF o Excel'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
        new OA\Response(response: 404, ref: '#/components/responses/NoEncontrado'),
        new OA\Response(response: 422, ref: '#/components/responses/ErrorValidacion'),
        new OA\Response(response: 429, ref: '#/components/responses/DemasiadasPeticiones'),
    ]
)]
#[OA\Get(
    path: '/api/admin/courses/pending-closure',
    operationId: 'pendingClosures',
    summary: 'Cursos pendientes de cierre',
    tags: ['Cursos'],
    security: [['bearerAuth' => []]],
    parameters: [
        new OA\Parameter(name: 'school_year_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'grade_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        new OA\Parameter(name: 'section_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
    ]
)]
#[OA\Get(
    path: '/api/teacher/dashboard',
    operationId: 'teacherDashboard',
    summary: 'Panel del profesor',
    tags: ['Cursos'],
    security: [['bearerAuth' => []]],
    responses: [
        new OA\Response(response: 200, description: 'Operación correcta'),
        new OA\Response(response: 401, ref: '#/components/responses/NoAutenticado'),
        new OA\Response(response: 403, ref: '#/components/responses/SinPermiso'),
    ]
)]
class CursosDoc
{
}
