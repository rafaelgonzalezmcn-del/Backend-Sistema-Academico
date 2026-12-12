<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Controllers\CsrfCookieController;
use App\Http\Controllers\ActaController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AdminAcademicHistoryController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\ArchivoController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClassScheduleController;
use App\Http\Controllers\CursoController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\EntregaController;
use App\Http\Controllers\GradeController;
use App\Http\Controllers\ModuloController;
use App\Http\Controllers\ParcialController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\SchoolYearController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\TareaController;
use App\Http\Controllers\TeacherDashboardController;
use App\Http\Controllers\UserAvailabilityController;
use App\Http\Controllers\UserBatchController;
use App\Http\Controllers\UserController;
use App\Models\Role;
use App\Models\User;

/*
|--------------------------------------------------------------------------
| Rutas de la API
|--------------------------------------------------------------------------
| Organización (diciembre de 2026; antes el mismo grupo de middleware se
| repetía 13 veces y había un grupo de autenticación dentro de otro):
|
|   1. Públicas ................ login, logout, archivos firmados
|   2. Usuarios con sesión ..... todo lo que comparte auth + usuario activo
|        2.1 Todos los roles     catálogos, perfil, aula (lectura), cursos, cierre
|        2.2 Solo estudiante     entregar
|        2.3 Profesor o admin    descargar y calificar entregas
|        2.4 Solo profesor       contenido del curso, tareas, parciales, panel
|   3. Administración .......... role:admin, con límites por tipo de operación
|   4. Ver un usuario .......... al final, porque /users/{user} no debe
|                                capturar /users/count ni /users/check-*
|
| Las URLs y la protección de cada ruta no cambiaron con esta reorganización.
*/

// Middleware común a todo usuario con sesión: token válido, usuario activo
// y 60 peticiones por minuto.
$conSesion = ['auth:sanctum', 'active', 'throttle:60,1'];

// Administración: token válido, rol admin y el límite indicado por minuto.
$admin = fn (int $porMinuto) => ['auth:sanctum', 'role:admin', "throttle:{$porMinuto},1"];

/*
|--------------------------------------------------------------------------
| 1. Públicas
|--------------------------------------------------------------------------
*/
Route::get('/sanctum/csrf-cookie', [CsrfCookieController::class, 'show']);

// Archivos privados (materiales, tareas, entregas): solo con una URL firmada
// y temporal que el backend genera después de verificar permisos
// (ver App\Support\ArchivoPrivado).
Route::get('/archivos', [ArchivoController::class, 'ver'])
    ->middleware(['signed', 'throttle:120,1'])
    ->name('archivos.ver');

// Login: 5 intentos por minuto por correo + IP y 60 por IP (ver AppServiceProvider)
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

// Logout: 5 por minuto para evitar abuso de sesiones
Route::post('/logout', [AuthController::class, 'logout'])->middleware('throttle:5,1');

/*
|--------------------------------------------------------------------------
| 2. Usuarios con sesión
|--------------------------------------------------------------------------
*/
Route::middleware($conSesion)->group(function () {

    // ---- 2.1 Todos los roles --------------------------------------------

    // Catálogos y horarios. Antes eran públicas: /sections/{id} devolvía
    // nombre y correo de los estudiantes sin iniciar sesión.
    Route::get('/school-years/active', [SchoolYearController::class, 'active']);
    Route::get('/school-years', [SchoolYearController::class, 'index']);
    Route::get('/school-years/{schoolYear}', [SchoolYearController::class, 'show']);
    Route::get('/grades', [GradeController::class, 'index']);
    Route::get('/grades/{grade}', [GradeController::class, 'show']);
    Route::get('/sections', [SectionController::class, 'index']);
    Route::get('/sections/{section}', [SectionController::class, 'show']);
    Route::get('/sections/{id}/schedule', [ClassScheduleController::class, 'sectionSchedule']);
    Route::get('/teachers/{id}/schedule', [ClassScheduleController::class, 'teacherSchedule']);
    Route::get('/students/{sectionId}/schedule', [ClassScheduleController::class, 'studentSchedule']);
    Route::get('/subjects', [SubjectController::class, 'index']);
    Route::get('/subjects/{subject}', [SubjectController::class, 'show']);
    Route::get('/subjects/{subject}/participantes', [SubjectController::class, 'participantes']);

    // Usuario actual y perfil
    Route::get('/me', function (Request $request) {
        return response()->json(['data' => $request->user()->load(['role', 'section'])]);
    });
    Route::put('/profile', [ProfileController::class, 'updateProfile']);
    Route::post('/profile/selfie', [ProfileController::class, 'uploadSelfie']);
    Route::get('/profile/selfie', [ProfileController::class, 'getSelfie']);
    Route::delete('/profile/selfie', [ProfileController::class, 'deleteSelfie']);
    Route::get('/users/{user}/selfie', [ProfileController::class, 'getUserSelfie']);

    // Horario propio, historial académico y conteo de horarios
    Route::get('/my-schedule', [ClassScheduleController::class, 'mySchedule']);
    Route::get('/students/{student}/courses', [SubjectController::class, 'getStudentCourses']);
    Route::get('/class-schedules/count', [ClassScheduleController::class, 'count']);

    // Aula virtual: lectura (cada controlador/Policy verifica el acceso)
    Route::get('/materias/{materiaId}/modulos', [ModuloController::class, 'index']);
    Route::get('/materiales/{material}/descargar', [ModuloController::class, 'downloadMaterial']);
    Route::get('/modulos/{moduloId}/tareas', [TareaController::class, 'index']);
    Route::get('/tareas/{tarea}', [TareaController::class, 'show']);
    Route::get('/tareas/{tarea}/descargar', [TareaController::class, 'downloadArchivo']);
    Route::get('/parametros/{parametroId}/tareas', [TareaController::class, 'tareasPorParametro']);
    Route::get('/modulos/{moduloId}/parciales', [ParcialController::class, 'index']);
    Route::get('/parciales/{parcialId}/parametros', [ParcialController::class, 'parametros']);
    Route::get('/modulos/{moduloId}/notas/resumen', [ParcialController::class, 'resumenNotas']);
    Route::get('/modulos/{moduloId}/notas/mis-notas', [ParcialController::class, 'misNotas']);
    Route::post('/modulos/{moduloId}/parciales/crear', [ParcialController::class, 'forzarCreacion']);

    // Cursos (materia + sección): datos, módulos, estado, cierre y acta.
    // Son las rutas principales del aula; CursoPolicy decide quién puede qué.
    Route::get('/cursos/{curso}', [CursoController::class, 'show']);
    Route::get('/cursos/{curso}/modulos', [ModuloController::class, 'indexCurso']);
    Route::get('/cursos/{curso}/participantes', [CursoController::class, 'participantes']);
    Route::get('/cursos/{curso}/estado', [CursoController::class, 'estado']);
    Route::post('/cursos/{curso}/cerrar', [CursoController::class, 'cerrar']);
    Route::post('/cursos/{curso}/estudiantes/{student}/cerrar', [CursoController::class, 'cerrarEstudiante']);
    Route::get('/cursos/{curso}/acta', [ActaController::class, 'descargarCurso'])->middleware('throttle:20,1');

    // Rutas ANTERIORES de cierre, estado y acta (por materia + sección).
    // Se conservan para no romper nada; buscan el curso y usan las de arriba.
    // Cierre de curso y acta: el controlador verifica que sea el admin
    // o el profesor titular del curso
    Route::get('/subjects/{subject}/sections/{section}/status', [SubjectController::class, 'getCourseStatus']);
    Route::get('/subjects/{subject}/sections/{section}/acta', [ActaController::class, 'descargar'])
        ->middleware('throttle:20,1');
    Route::post('/subjects/{subject}/sections/{section}/close', [SubjectController::class, 'closeCourse']);
    Route::post('/students/{student}/subjects/{subject}/sections/{section}/close', [SubjectController::class, 'closeStudentCourse']);
    Route::get('/admin/courses/pending-closure', [SubjectController::class, 'listPendingClosures']);

    // ---- 2.2 Solo estudiante --------------------------------------------
    // (mi-entrega va antes que /entregas/{tarea} por ser más específica)
    Route::middleware('role:estudiante')->group(function () {
        Route::get('/my-subjects-student', [SubjectController::class, 'mySubjectsForStudent']);
        Route::get('/entregas/{tarea}/mi-entrega', [EntregaController::class, 'show']);
        Route::post('/entregas/{tarea}', [EntregaController::class, 'store']);
        Route::delete('/entregas/{entrega}', [EntregaController::class, 'destroy']);
    });

    // ---- 2.3 Profesor o admin -------------------------------------------
    Route::middleware('role:profesor,admin')->group(function () {
        Route::get('/entregas/descargar/{entrega}', [EntregaController::class, 'download']);
        Route::put('/entregas/calificar/{entrega}', [EntregaController::class, 'calificar']);
        Route::post('/calificar-estudiante', [EntregaController::class, 'calificarDirecto']);
    });

    // Lista de entregas de una tarea: todos los roles; el controlador decide
    // qué datos devolver. Va después de las rutas más específicas.
    Route::get('/entregas/{tarea}', [EntregaController::class, 'index']);

    // ---- 2.4 Solo profesor ----------------------------------------------
    // El admin supervisa: ve todo, pero no crea ni edita el contenido del curso.
    Route::middleware('role:profesor')->group(function () {
        Route::get('/my-subjects', [SubjectController::class, 'mySubjects']);
        Route::get('/teacher/dashboard', [TeacherDashboardController::class, 'dashboard']);
        Route::get('/teacher/courses/stats', [TeacherDashboardController::class, 'courseStats']);

        // Módulos y materiales
        Route::post('/cursos/{curso}/modulos', [ModuloController::class, 'storeCurso']);
        Route::post('/modulos', [ModuloController::class, 'store']);
        Route::put('/modulos/{modulo}', [ModuloController::class, 'update']);
        Route::delete('/modulos/{modulo}', [ModuloController::class, 'destroy']);
        Route::post('/modulos/{modulo}/materiales', [ModuloController::class, 'uploadMaterial']);
        Route::delete('/materiales/{material}', [ModuloController::class, 'destroyMaterial']);

        // Tareas
        Route::post('/tareas', [TareaController::class, 'store']);
        Route::put('/tareas/{tarea}', [TareaController::class, 'update']);
        Route::delete('/tareas/{tarea}', [TareaController::class, 'destroy']);

        // Parciales y parámetros
        Route::post('/parciales', [ParcialController::class, 'store']);
        Route::put('/parciales/{parcial}', [ParcialController::class, 'update']);
        Route::post('/parciales/{parcialId}/parametros', [ParcialController::class, 'storeParametro']);
        Route::put('/parametros/{parametro}', [ParcialController::class, 'updateParametro']);
        Route::delete('/parametros/{parametro}', [ParcialController::class, 'destroyParametro']);
    });
});

/*
|--------------------------------------------------------------------------
| 3. Administración
|--------------------------------------------------------------------------
*/

// Consultas y gestión de usuarios (60 por minuto)
Route::middleware($admin(60))->group(function () {
    Route::get('/roles', function () {
        return response()->json(['data' => Role::all()]);
    });
    Route::get('/teachers', function () {
        return response()->json(['data' =>
            User::whereHas('role', fn ($q) => $q->where('name', 'profesor'))
                ->where('activo', true)
                ->get(['id', 'first_name', 'last_name', 'email'])
        ]);
    });

    // CRUD de usuarios (el detalle /users/{user} está en la sección 4)
    Route::apiResource('users', UserController::class)->except(['show']);
    Route::patch('/users/{user}/assign-section', [UserController::class, 'assignSection']);
    Route::get('/users/count', [UserController::class, 'count']);

    // Historial académico, elegibilidad y promoción
    Route::get('/admin/students/{student}/academic-history', [AdminAcademicHistoryController::class, 'studentHistory']);
    Route::get('/admin/sections/{section}/academic-summary', [AdminAcademicHistoryController::class, 'sectionSummary']);
    Route::get('/admin/students/{student}/promotion-eligibility', [PromotionController::class, 'checkEligibility']);
    Route::post('/admin/promotions/check-batch-eligibility', [PromotionController::class, 'checkBatchEligibility']);
    Route::post('/admin/students/{student}/promote', [PromotionController::class, 'promoteStudent']);
    Route::post('/admin/sections/{section}/promote-all', [PromotionController::class, 'promoteSection']);

    // Registro de actividad
    Route::get('/activity-logs', [ActivityLogController::class, 'index']);
    Route::get('/activity-logs/count', [ActivityLogController::class, 'count']);
});

// Operaciones que modifican datos o consultan en tiempo real (30 por minuto)
Route::middleware($admin(30))->group(function () {
    // Operaciones masivas de usuarios
    Route::patch('/admin/users/batch-assign-section', [UserBatchController::class, 'batchAssignSection']);
    Route::patch('/admin/users/batch-deactivate', [UserBatchController::class, 'batchDeactivate']);
    Route::post('/admin/users/batch-preview', [UserBatchController::class, 'batchPreview']);

    // Validaciones en tiempo real de los formularios
    Route::get('/users/check-identification', [UserAvailabilityController::class, 'checkIdentification']);
    Route::get('/users/check-email', [UserAvailabilityController::class, 'checkEmail']);
    Route::get('/users/check-availability', [UserAvailabilityController::class, 'checkAvailability']);

    // Matrícula
    Route::post('/admin/enrollments', [EnrollmentController::class, 'enroll']);
    Route::get('/admin/enrollments/available-sections', [EnrollmentController::class, 'availableSections']);
    Route::get('/admin/enrollments/check-student/{student}', [EnrollmentController::class, 'checkStudent']);

    // Estructura académica
    Route::post('/school-years', [SchoolYearController::class, 'store']);
    Route::put('/school-years/{schoolYear}', [SchoolYearController::class, 'update']);
    Route::delete('/school-years/{schoolYear}', [SchoolYearController::class, 'destroy']);
    Route::put('/school-years/{id}/activate', [SchoolYearController::class, 'activate']);
    Route::post('/grades', [GradeController::class, 'store']);
    Route::put('/grades/{grade}', [GradeController::class, 'update']);
    Route::delete('/grades/{grade}', [GradeController::class, 'destroy']);
    Route::post('/sections', [SectionController::class, 'store']);
    Route::put('/sections/{section}', [SectionController::class, 'update']);
    Route::delete('/sections/{section}', [SectionController::class, 'destroy']);
    Route::post('/subjects', [SubjectController::class, 'store']);
    Route::put('/subjects/{subject}', [SubjectController::class, 'update']);
    Route::delete('/subjects/{subject}', [SubjectController::class, 'destroy']);

    // Horarios y cursos
    Route::apiResource('class-schedules', ClassScheduleController::class);
    Route::put('/cursos/{curso}/profesor', [CursoController::class, 'cambiarProfesor']);
    Route::post('/cursos/{curso}/reabrir', [CursoController::class, 'reabrir']);
});

// Panel de métricas: está en caché, por eso admite más consultas (120 por minuto)
Route::middleware($admin(120))->group(function () {
    Route::get('/admin/dashboard/stats', [AdminDashboardController::class, 'stats']);
});

/*
|--------------------------------------------------------------------------
| 4. Ver un usuario (la Policy decide quién puede ver a quién)
|--------------------------------------------------------------------------
| Va al final: si estuviera antes, /users/count y /users/check-* se tomarían
| como /users/{user} con user = "count".
*/
Route::get('/users/{user}', [UserController::class, 'show'])->middleware($conSesion);
