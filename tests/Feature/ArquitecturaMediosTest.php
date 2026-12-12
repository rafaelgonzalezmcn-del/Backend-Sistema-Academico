<?php

/**
 * Hallazgos de prioridad media (y AR-2) de la revisión de arquitectura
 * (ANALISIS_ARQUITECTURA.md):
 * - AR-2 / AR-8: rutas del aula por curso_id; las rutas anteriores siguen funcionando.
 * - AR-5: controladores divididos y estadísticas en DashboardService.
 * - AR-6: permisos en Policies (CursoPolicy, UserPolicy, SectionPolicy).
 * - AR-7: respuestas con el formato común { data, message?, meta? }.
 */

use App\Models\Entrega;
use App\Models\Modulo;
use App\Models\StudentCourse;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('local');
    $this->e = escenarioAcademico();
    $this->curso = $this->e->curso;
});

/** Cambia de usuario dentro de una misma prueba. */
function como($usuario): void
{
    app('auth')->forgetGuards();
    Sanctum::actingAs($usuario);
}

describe('AR-2 - Aula por curso', function () {

    test('estado del curso: lo ven quienes tienen acceso al curso', function () {
        foreach ([$this->e->admin, $this->e->profesor, $this->e->estudiante] as $usuario) {
            como($usuario);
            $this->getJson("/api/cursos/{$this->curso->id}/estado")
                ->assertOk()
                ->assertJsonPath('data.is_closed', false)
                ->assertJsonPath('data.curso_id', $this->curso->id);
        }

        foreach ([$this->e->otroProfesor, $this->e->ajeno] as $usuario) {
            como($usuario);
            $this->getJson("/api/cursos/{$this->curso->id}/estado")
                ->assertStatus(403)
                ->assertJsonPath('message', 'No tienes acceso a este curso');
        }
    });

    test('participantes: el profesor y los estudiantes activos de la sección', function () {
        como($this->e->estudiante);

        $r = $this->getJson("/api/cursos/{$this->curso->id}/participantes")->assertOk();

        $ids = collect($r->json('data'))->pluck('id');
        expect($ids)->toContain($this->e->profesor->id, $this->e->estudiante->id, $this->e->companero->id)
            ->and($ids)->not->toContain($this->e->ajeno->id)
            ->and($r->json('data.0.rol'))->toBe('profesor')
            ->and($r->json('meta.estudiantes'))->toBe(2);

        como($this->e->ajeno);
        $this->getJson("/api/cursos/{$this->curso->id}/participantes")->assertStatus(403);
    });

    test('cerrar: pide confirmación si quedan tareas abiertas y luego cierra', function () {
        crearTarea($this->e, ['fecha_limite' => now()->addDays(3)]);
        como($this->e->profesor);

        $this->postJson("/api/cursos/{$this->curso->id}/cerrar")
            ->assertStatus(409)
            ->assertJsonPath('data.requiere_confirmacion', true);

        $this->postJson("/api/cursos/{$this->curso->id}/cerrar", ['confirmar' => true])->assertOk();
        expect($this->curso->fresh()->estaCerrado())->toBeTrue();

        // Ya cerrado: el servicio responde 422
        $this->postJson("/api/cursos/{$this->curso->id}/cerrar", ['confirmar' => true])->assertStatus(422);
    });

    test('cerrar: un profesor ajeno o un estudiante reciben 403', function () {
        foreach ([$this->e->otroProfesor, $this->e->estudiante] as $usuario) {
            como($usuario);
            $this->postJson("/api/cursos/{$this->curso->id}/cerrar", ['confirmar' => true])
                ->assertStatus(403)
                ->assertJsonPath('message', 'No tienes autorización para cerrar este curso');
        }
        expect($this->curso->fresh()->estaCerrado())->toBeFalse();
    });

    test('cerrar para un solo estudiante por curso', function () {
        como($this->e->profesor);

        $this->postJson("/api/cursos/{$this->curso->id}/estudiantes/{$this->e->estudiante->id}/cerrar")
            ->assertOk()
            ->assertJsonPath('data.student_id', $this->e->estudiante->id);

        // El curso sigue abierto para los demás
        expect($this->curso->fresh()->estaCerrado())->toBeFalse();

        // Un usuario que no es estudiante: 422
        $this->postJson("/api/cursos/{$this->curso->id}/estudiantes/{$this->e->profesor->id}/cerrar")
            ->assertStatus(422);
    });

    test('acta por curso: admin y profesor titular sí, el resto no', function () {
        foreach ([$this->e->admin, $this->e->profesor] as $usuario) {
            como($usuario);
            $this->get("/api/cursos/{$this->curso->id}/acta")->assertOk();
        }
        foreach ([$this->e->otroProfesor, $this->e->estudiante] as $usuario) {
            como($usuario);
            $this->getJson("/api/cursos/{$this->curso->id}/acta")->assertStatus(403);
        }
    });

    test('las rutas anteriores por materia y sección siguen funcionando', function () {
        $base = "/api/subjects/{$this->e->materia->id}/sections/{$this->e->seccionA->id}";
        como($this->e->profesor);

        $this->getJson("{$base}/status")->assertOk()->assertJsonPath('data.curso_id', $this->curso->id);
        $this->get("{$base}/acta")->assertOk();
        $this->postJson("{$base}/close", ['confirmar' => true])->assertOk();
        expect($this->curso->fresh()->estaCerrado())->toBeTrue();

        // Una materia que no se dicta en la sección: el admin recibe 422 y un profesor 403
        $otraMateria = \App\Models\Subject::factory()->create();
        $baseSinCurso = "/api/subjects/{$otraMateria->id}/sections/{$this->e->seccionA->id}";
        como($this->e->admin);
        $this->postJson("{$baseSinCurso}/close")->assertStatus(422);
        $this->getJson("{$baseSinCurso}/acta")->assertStatus(422);
        como($this->e->profesor);
        $this->postJson("{$baseSinCurso}/close")->assertStatus(403);
        $this->getJson("{$baseSinCurso}/acta")->assertStatus(403);
    });

    test('los módulos incluyen el curso al que pertenecen', function () {
        como($this->e->estudiante);

        $this->getJson("/api/cursos/{$this->curso->id}/modulos")
            ->assertOk()
            ->assertJsonPath('data.0.curso_id', $this->curso->id)
            ->assertJsonPath('meta.curso.id', $this->curso->id);
    });
});

describe('AR-5 - Controladores divididos y estadísticas en un servicio', function () {

    test('las rutas de usuarios siguen respondiendo igual tras dividir el controlador', function () {
        como($this->e->admin);

        $this->getJson('/api/users')->assertOk()->assertJsonStructure(['data', 'meta' => ['current_page', 'total']]);
        $this->getJson('/api/users/check-email?email=' . $this->e->admin->email)
            ->assertOk()->assertJsonPath('data.available', false);

        $this->postJson('/api/admin/users/batch-preview', [
            'user_ids' => [$this->e->estudiante->id],
            'action' => 'deactivate',
        ])->assertOk()->assertJsonStructure(['data' => ['will_update', 'will_fail', 'total', 'details']]);

        como($this->e->estudiante);
        $this->getJson('/api/profile/selfie')->assertStatus(404);
        $this->putJson('/api/profile', [
            'first_name' => 'Nuevo',
            'email' => $this->e->estudiante->email,
        ])->assertOk();
    });

    test('panel del admin: estadísticas con el formato común', function () {
        como($this->e->admin);

        $this->getJson('/api/admin/dashboard/stats')
            ->assertOk()
            ->assertJsonStructure(['data' => [
                'active_students', 'active_teachers', 'pending_closures', 'full_sections',
                'total_sections', 'unassigned_student_ids', 'promotion_eligible_ids',
            ]]);
    });

    test('panel del profesor: cuenta sus cursos y estudiantes por curso', function () {
        StudentCourse::factory()->create([
            'curso_id' => $this->curso->id,
            'student_id' => $this->e->estudiante->id,
            'subject_id' => $this->e->materia->id,
            'section_id' => $this->e->seccionA->id,
            'school_year_id' => $this->e->seccionA->school_year_id,
            'final_grade' => 80,
            'status' => 'aprobado',
        ]);
        como($this->e->profesor);

        $this->getJson('/api/teacher/dashboard')
            ->assertOk()
            ->assertJsonPath('data.summary.total_courses', 1)
            ->assertJsonPath('data.summary.total_students', 2)
            ->assertJsonPath('data.summary.open_courses', 1);

        $this->getJson('/api/teacher/courses/stats')
            ->assertOk()
            ->assertJsonPath('data.courses.0.curso_id', $this->curso->id)
            ->assertJsonPath('data.courses.0.registered_students', 1)
            ->assertJsonPath('data.courses.0.approved_count', 1);
    });
});

describe('AR-6 - Permisos en Policies', function () {

    test('historial académico: el propio estudiante, su profesor y el admin', function () {
        $url = "/api/students/{$this->e->estudiante->id}/courses";

        foreach ([$this->e->estudiante, $this->e->profesor, $this->e->admin] as $usuario) {
            como($usuario);
            $this->getJson($url)->assertOk();
        }
        foreach ([$this->e->companero, $this->e->otroProfesor] as $usuario) {
            como($usuario);
            $this->getJson($url)
                ->assertStatus(403)
                ->assertJsonPath('message', 'No tienes permiso para ver el historial académico de este estudiante');
        }
    });

    test('selfie: compañeros de sección y su profesor sí; alguien de otra sección no', function () {
        $url = "/api/users/{$this->e->estudiante->id}/selfie";

        foreach ([$this->e->companero, $this->e->profesor, $this->e->admin] as $usuario) {
            como($usuario);
            $this->getJson($url)->assertStatus(404); // tiene permiso; no hay foto
        }
        como($this->e->ajeno);
        $this->getJson($url)
            ->assertStatus(403)
            ->assertJsonPath('message', 'No tienes acceso a la selfie de este usuario');
    });

    test('la lista de estudiantes de una sección solo la ven el admin y su profesor', function () {
        $url = "/api/sections/{$this->e->seccionA->id}";

        como($this->e->profesor);
        expect($this->getJson($url)->assertOk()->json('data.students'))->not->toBeNull();

        foreach ([$this->e->otroProfesor, $this->e->estudiante] as $usuario) {
            como($usuario);
            expect($this->getJson($url)->assertOk()->json('data.students'))->toBeNull();
        }
    });
});

describe('AR-1 - El aula carga módulos y tareas en una sola petición', function () {

    test('al estudiante le llegan las tareas de cada módulo con SU entrega', function () {
        $tarea = crearTarea($this->e);
        $otra = crearTarea($this->e, ['titulo' => 'Sin entregar']);
        Entrega::create([
            'tarea_id' => $tarea->id,
            'estudiante_id' => $this->e->estudiante->id,
            'fecha_entrega' => now(),
            'archivo' => 'entregas/prueba.pdf',
            'nota' => 8,
        ]);
        // La entrega del compañero no debe aparecer como suya
        Entrega::create(['tarea_id' => $otra->id, 'estudiante_id' => $this->e->companero->id, 'fecha_entrega' => now()]);
        como($this->e->estudiante);

        $tareas = collect($this->getJson("/api/cursos/{$this->curso->id}/modulos")->assertOk()->json('data.0.tareas'))->keyBy('id');

        expect($tareas)->toHaveCount(2)
            ->and($tareas[$tarea->id]['ha_entregado'])->toBeTrue()
            ->and($tareas[$tarea->id]['mi_entrega']['nota'])->toEqual(8)
            ->and($tareas[$tarea->id]['mi_entrega']['archivo_url'])->not->toBeNull()
            ->and($tareas[$otra->id]['ha_entregado'])->toBeFalse()
            ->and($tareas[$tarea->id])->not->toHaveKey('resumen_entregas');
    });

    test('al profesor le llega el resumen de entregas de cada tarea, igual que en /entregas/{tarea}', function () {
        $tarea = crearTarea($this->e);
        Entrega::create(['tarea_id' => $tarea->id, 'estudiante_id' => $this->e->estudiante->id, 'fecha_entrega' => now()]);
        como($this->e->profesor);

        $enModulos = $this->getJson("/api/cursos/{$this->curso->id}/modulos")->assertOk()->json('data.0.tareas.0.resumen_entregas');
        $enEntregas = $this->getJson("/api/entregas/{$tarea->id}")->assertOk()->json('meta.resumen');

        expect($enModulos)->toBe($enEntregas)
            ->and($enModulos['total_entregados'])->toBe(1)
            ->and($enModulos['total_estudiantes'])->toBe(2);
    });
});

describe('AR-7 - Formato común de respuestas', function () {

    test('ningún controlador arma la respuesta JSON a mano: todos usan ApiResponse', function () {
        $aMano = collect(glob(app_path('Http/Controllers/*.php')))
            ->filter(fn ($archivo) => str_contains(file_get_contents($archivo), 'response()->json('))
            ->map(fn ($archivo) => basename($archivo))
            ->values()
            ->all();

        expect($aMano)->toBe([]);
    });
});
