<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Datos generales de la documentación Swagger (OpenAPI) y piezas reutilizables.
 *
 * Este archivo solo contiene documentación escrita como atributos de PHP 8
 * (#[OA\...]); no tiene código que se ejecute. Las respuestas de error se
 * definen una sola vez aquí y los demás archivos de esta carpeta las usan con
 * ref: '#/components/responses/<Nombre>'.
 *
 * Por qué atributos y no comentarios "@OA\...": la versión instalada de
 * swagger-php (6.x) solo lee los comentarios si además se instala el paquete
 * doctrine/annotations. Los atributos funcionan sin agregar dependencias.
 */
#[OA\Info(
    version: '1.0.0',
    title: 'Sistema Académico API',
    description: "API REST del Sistema de Gestión Académica.\n\n"
        . "## Autenticación\n\n"
        . "1. Envíe sus credenciales a POST /api/login.\n"
        . "2. Copie el token de la respuesta.\n"
        . "3. Pulse **Authorize** y pegue el token (sin la palabra Bearer).\n\n"
        . "## Roles\n\n"
        . "- **Admin:** administra usuarios, estructura académica, matrícula y cierre de cursos.\n"
        . "- **Profesor:** gestiona el contenido, las tareas y las notas de sus cursos.\n"
        . "- **Estudiante:** ve sus materias, entrega tareas y consulta sus notas.",
    contact: new OA\Contact(name: 'Desarrollo', email: 'admin@academico.local'),
    license: new OA\License(name: 'MIT', url: 'https://opensource.org/licenses/MIT')
)]
#[OA\Server(url: 'http://127.0.0.1:8000', description: 'Servidor de desarrollo')]
#[OA\SecurityScheme(
    securityScheme: 'bearerAuth',
    type: 'http',
    description: 'Token de Sanctum obtenido en POST /api/login',
    scheme: 'bearer'
)]
#[OA\Schema(
    schema: 'User',
    type: 'object',
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'first_name', type: 'string'),
        new OA\Property(property: 'last_name', type: 'string'),
        new OA\Property(property: 'email', type: 'string', format: 'email'),
        new OA\Property(property: 'identification_number', type: 'string'),
        new OA\Property(property: 'phone', type: 'string'),
        new OA\Property(property: 'role', type: 'object'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'section', type: 'object'),
    ]
)]
#[OA\Schema(
    schema: 'ErrorResponse',
    type: 'object',
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Los datos enviados no son válidos.'),
        new OA\Property(property: 'errors', type: 'object', example: ['campo' => ['El campo es obligatorio.']]),
    ]
)]
#[OA\Response(
    response: 'NoAutenticado',
    description: 'No autenticado: falta el token o ya no es válido',
    content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
)]
#[OA\Response(
    response: 'SinPermiso',
    description: 'Sin permisos: el rol o el usuario no tiene acceso a este recurso',
    content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
)]
#[OA\Response(
    response: 'NoEncontrado',
    description: 'No encontrado',
    content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
)]
#[OA\Response(
    response: 'ErrorValidacion',
    description: 'Error de validación: revise el objeto errors',
    content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
)]
#[OA\Response(
    response: 'DemasiadasPeticiones',
    description: 'Demasiadas peticiones: espere un minuto',
    content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
)]
class Esquemas
{
}
