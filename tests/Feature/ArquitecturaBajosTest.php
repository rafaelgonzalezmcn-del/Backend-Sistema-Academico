<?php

/**
 * Hallazgos de prioridad baja de la revisión de arquitectura
 * (ANALISIS_ARQUITECTURA.md, AR-9 a AR-15).
 *
 * Estas pruebas comprueban que lo reorganizado sigue funcionando igual:
 * - AR-9: las rutas reorganizadas conservan su protección.
 * - AR-10: las validaciones movidas a Form Requests responden igual que antes.
 * - AR-12: el seeder de simulación crea datos coherentes con los cursos.
 * - AR-13: la documentación Swagger se genera e incluye los endpoints principales.
 */

use App\Models\Curso;
use App\Models\Modulo;
use App\Models\Section;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

describe('AR-9 - Rutas reorganizadas', function () {

    beforeEach(function () {
        Storage::fake('local');
        $this->e = escenarioAcademico();
    });

    test('sin sesión, las rutas protegidas responden 401', function () {
        foreach (['/api/me', '/api/sections', '/api/my-subjects', '/api/users/count', '/api/class-schedules'] as $url) {
            $this->getJson($url)->assertStatus(401);
        }
    });

    test('las rutas de admin rechazan al profesor y al estudiante', function () {
        foreach ([$this->e->profesor, $this->e->estudiante] as $usuario) {
            Sanctum::actingAs($usuario);
            $this->getJson('/api/users')->assertStatus(403);
            $this->getJson('/api/users/count')->assertStatus(403);
            $this->postJson('/api/admin/enrollments', [])->assertStatus(403);
        }
    });

    test('/users/count no se confunde con /users/{user}', function () {
        Sanctum::actingAs($this->e->admin);
        $this->getJson('/api/users/count')->assertOk();
    });

    test('mi-entrega es solo para estudiantes y descargar/calificar solo para profesor o admin', function () {
        $tarea = crearTarea($this->e);

        Sanctum::actingAs($this->e->profesor);
        $this->getJson("/api/entregas/{$tarea->id}/mi-entrega")->assertStatus(403);
        $this->getJson("/api/entregas/{$tarea->id}")->assertOk();

        // El estudiante sí llega a la ruta: como todavía no entregó, responde 404
        // ("no hay entrega"), no 403 ("no tienes permiso")
        Sanctum::actingAs($this->e->estudiante);
        $this->getJson("/api/entregas/{$tarea->id}/mi-entrega")->assertStatus(404);
        // Calificar es solo para profesor o admin (se usa la ruta sin {entrega}
        // para que el 403 no quede tapado por un 404 de "entrega no existe")
        $this->postJson('/api/calificar-estudiante', [
            'tarea_id' => $tarea->id,
            'estudiante_id' => $this->e->estudiante->id,
            'nota' => 5,
        ])->assertStatus(403);
    });

    test('el contenido del curso solo lo crea el profesor (el admin supervisa)', function () {
        Sanctum::actingAs($this->e->admin);
        $this->postJson('/api/tareas', [])->assertStatus(403);

        Sanctum::actingAs($this->e->profesor);
        $this->postJson('/api/tareas', [])->assertStatus(422);
    });
});

describe('AR-10 - Validaciones en Form Requests', function () {

    beforeEach(function () {
        Storage::fake('local');
        $this->e = escenarioAcademico();
        Sanctum::actingAs($this->e->admin);
    });

    test('las operaciones masivas aceptan como máximo 200 usuarios y muestran un solo mensaje', function () {
        $ids = range(1, 201);

        foreach ([
            ['patch', '/api/admin/users/batch-deactivate', ['user_ids' => $ids]],
            ['patch', '/api/admin/users/batch-assign-section', ['user_ids' => $ids, 'section_id' => $this->e->seccionA->id]],
            ['post', '/api/admin/users/batch-preview', ['user_ids' => $ids, 'action' => 'deactivate']],
        ] as [$metodo, $url, $datos]) {
            $respuesta = $this->{$metodo . 'Json'}($url, $datos)->assertStatus(422);

            expect($respuesta->json('errors.user_ids.0'))->toBe('Máximo 200 usuarios por operación masiva')
                ->and($respuesta->json('errors'))->toHaveCount(1);
        }
    });

    test('check-identification ignora guiones y funciona con pasaportes', function () {
        User::factory()->estudiante()->create(['identification_number' => 'AB998877']);

        $this->getJson('/api/users/check-identification?number=ab-998877')
            ->assertOk()
            ->assertJsonPath('data.available', false);

        $this->getJson('/api/users/check-identification?number=ZZ-000111')
            ->assertOk()
            ->assertJsonPath('data.available', true);

        $this->getJson('/api/users/check-identification')->assertStatus(422);
    });

    test('la matrícula de un estudiante nuevo valida y limpia los datos', function () {
        $this->postJson('/api/admin/enrollments', [])->assertStatus(422);

        $this->postJson('/api/admin/enrollments', [
            'first_name' => '  ana   maría ',
            'last_name' => 'pérez',
            'email' => '  ANA.NUEVA@Prueba.com ',
            'password' => 'Prueba123',
            'section_id' => $this->e->seccionA->id,
        ])->assertStatus(201);

        $nueva = User::where('email', 'ana.nueva@prueba.com')->first();
        expect($nueva)->not->toBeNull()
            ->and($nueva->section_id)->toBe($this->e->seccionA->id);
    });

    test('la matrícula de un estudiante existente exige una sección válida', function () {
        $this->postJson('/api/admin/enrollments', [
            'student_id' => $this->e->ajeno->id,
            'section_id' => 999999,
        ])->assertStatus(422)->assertJsonValidationErrors(['section_id']);
    });

    test('reabrir un curso exige un motivo de al menos 10 caracteres', function () {
        $this->postJson("/api/cursos/{$this->e->curso->id}/reabrir", ['motivo' => 'corto'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['motivo']);
    });

    test('el acta solo acepta los formatos pdf y xlsx', function () {
        $this->get("/api/subjects/{$this->e->materia->id}/sections/{$this->e->seccionA->id}/acta?formato=doc", ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['formato']);
    });
});

describe('AR-12 - Seeder de simulación de años lectivos', function () {

    test('crea cursos y módulos coherentes con el modelo actual', function () {
        $this->seed(\Database\Seeders\RoleAndAdminSeeder::class);
        $this->seed(\Database\Seeders\SimulateAcademicYearsSeeder::class);

        // Hay un solo año activo: el 3
        expect(DB::table('school_years')->where('active', true)->pluck('id')->all())->toBe([3]);

        // Todos los horarios quedaron enlazados a un curso
        expect(DB::table('class_schedules')->whereNull('curso_id')->count())->toBe(0)
            ->and(Curso::count())->toBeGreaterThan(0);

        // Todos los módulos pertenecen a un curso (ya no se usa materia_id + section_id sueltos)
        expect(Modulo::count())->toBeGreaterThan(0)
            ->and(Modulo::whereNull('curso_id')->count())->toBe(0);

        // Los cursos de años anteriores están cerrados y los del año activo, abiertos
        $cursosAnteriores = Curso::whereHas('section', fn ($q) => $q->whereIn('school_year_id', [1, 2]))->get();
        $cursosActivos = Curso::whereHas('section', fn ($q) => $q->where('school_year_id', 3))->get();

        expect($cursosAnteriores)->not->toBeEmpty()
            ->and($cursosAnteriores->every(fn ($c) => $c->estaCerrado()))->toBeTrue()
            ->and($cursosActivos)->not->toBeEmpty()
            ->and($cursosActivos->contains(fn ($c) => $c->estaCerrado()))->toBeFalse();

        // Las secuencias de PostgreSQL quedaron sincronizadas: se puede crear una sección nueva
        $nueva = Section::create([
            'grade_id' => DB::table('grades')->value('id'),
            'school_year_id' => 3,
            'name' => 'Z',
        ]);
        expect($nueva->id)->toBeGreaterThan(DB::table('sections')->where('id', '<>', $nueva->id)->max('id'));
    });
});

describe('AR-13 - Documentación Swagger', function () {

    test('se genera sin errores e incluye los endpoints principales', function () {
        $carpeta = storage_path('framework/swagger-prueba');
        File::deleteDirectory($carpeta);
        config(['l5-swagger.defaults.paths.docs' => $carpeta]);

        expect(Artisan::call('l5-swagger:generate'))->toBe(0);

        $doc = json_decode(File::get($carpeta . '/openapi.json'), true);

        foreach ([
            '/api/login', '/api/users', '/api/cursos/{curso}', '/api/tareas', '/api/entregas/{id}',
            '/api/parciales', '/api/class-schedules', '/api/school-years', '/api/sections',
            '/api/admin/enrollments', '/api/admin/students/{student}/promote', '/api/cursos/{curso}/modulos',
        ] as $ruta) {
            expect($doc['paths'])->toHaveKey($ruta);
        }

        expect($doc['components']['securitySchemes'])->toHaveKey('bearerAuth');

        File::deleteDirectory($carpeta);
    });
});
