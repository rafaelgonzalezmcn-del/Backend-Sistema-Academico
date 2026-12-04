<?php

/**
 * Correcciones de los hallazgos críticos del informe de pruebas
 * (4 de diciembre de 2026).
 */

use App\Models\Section;
use App\Models\StudentCourse;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('local');
    $this->e = escenarioAcademico();
});

describe('C1 - No se puede eliminar una sección en uso', function () {

    test('una sección con estudiantes, horarios y cursos no se elimina', function () {
        Sanctum::actingAs($this->e->admin);

        $r = $this->deleteJson("/api/sections/{$this->e->seccionA->id}")->assertStatus(409);

        expect($r->json('message'))->toContain('estudiante')
            ->and($r->json('message'))->toContain('horario');
        $this->assertNotSoftDeleted('sections', ['id' => $this->e->seccionA->id]);

        // Los estudiantes y el aula del profesor siguen funcionando
        Sanctum::actingAs($this->e->profesor);
        $this->getJson("/api/cursos/{$this->e->curso->id}/modulos")->assertOk();
    });

    test('una sección solo con estudiantes (sin horarios) tampoco se elimina', function () {
        $seccion = Section::factory()->create();
        User::factory()->estudiante()->create(['activo' => false, 'section_id' => $seccion->id]);
        Sanctum::actingAs($this->e->admin);

        $this->deleteJson("/api/sections/{$seccion->id}")->assertStatus(409);
    });

    test('una sección con historial académico se conserva', function () {
        $seccion = Section::factory()->create();
        StudentCourse::create([
            'student_id' => $this->e->estudiante->id,
            'subject_id' => $this->e->materia->id,
            'section_id' => $seccion->id,
            'school_year_id' => $seccion->school_year_id,
            'status' => 'aprobado',
        ]);
        Sanctum::actingAs($this->e->admin);

        $this->deleteJson("/api/sections/{$seccion->id}")->assertStatus(409);
    });

    test('una sección vacía sí se elimina', function () {
        $vacia = Section::factory()->create();
        Sanctum::actingAs($this->e->admin);

        $this->deleteJson("/api/sections/{$vacia->id}")->assertOk();
        $this->assertSoftDeleted('sections', ['id' => $vacia->id]);
    });
});

describe('C2 - El sistema no se queda sin administrador', function () {

    test('un admin no puede cambiarse su propio rol', function () {
        Sanctum::actingAs($this->e->admin);
        $rolEstudiante = \App\Models\Role::where('name', 'estudiante')->value('id');

        $this->putJson("/api/users/{$this->e->admin->id}", ['role_id' => $rolEstudiante])
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'propio rol'));

        expect($this->e->admin->fresh()->isAdmin())->toBeTrue();
    });

    test('puede editar sus datos enviando su mismo rol', function () {
        Sanctum::actingAs($this->e->admin);

        $this->putJson("/api/users/{$this->e->admin->id}", [
            'first_name' => 'Nombre nuevo',
            'role_id' => $this->e->admin->role_id,
        ])->assertOk();
    });

    test('tampoco puede desactivarse ni eliminarse a sí mismo', function () {
        Sanctum::actingAs($this->e->admin);

        $this->putJson("/api/users/{$this->e->admin->id}", ['activo' => false])->assertStatus(422);
        $this->deleteJson("/api/users/{$this->e->admin->id}")->assertStatus(403);
        expect($this->e->admin->fresh()->activo)->toBeTrue();
    });

    test('otro admin sí puede cambiarle el rol', function () {
        $otroAdmin = User::factory()->admin()->create(['activo' => true]);
        Sanctum::actingAs($this->e->admin);
        $rolProfesor = \App\Models\Role::where('name', 'profesor')->value('id');

        $this->putJson("/api/users/{$otroAdmin->id}", ['role_id' => $rolProfesor])->assertOk();
    });
});

describe('C3 - Sin ninguna nota no cuenta como aprobado', function () {

    beforeEach(function () {
        $this->e->seccionA->schoolYear->update(['active' => true]);
        $this->tarea = crearTarea($this->e, ['fecha_limite' => now()->subDay(), 'puntaje_maximo' => 10]);
        // Solo el compañero tiene nota; el estudiante no entregó nada
        \App\Models\Entrega::create([
            'tarea_id' => $this->tarea->id, 'estudiante_id' => $this->e->companero->id,
            'nota' => 9, 'fecha_entrega' => now()->subDays(2),
        ]);
        $this->e->parametro->update(['porcentaje' => 100]);

        Sanctum::actingAs($this->e->profesor);
        $this->postJson("/api/subjects/{$this->e->materia->id}/sections/{$this->e->seccionA->id}/close", ['confirmar' => true])
            ->assertOk();
    });

    test('el estudiante sin notas no es elegible para promoción', function () {
        Sanctum::actingAs($this->e->admin);

        $r = $this->getJson("/api/admin/students/{$this->e->estudiante->id}/promotion-eligibility")->assertOk();

        expect($r->json('data.eligible'))->toBeFalse()
            ->and($r->json('data.subjects_approved'))->toBe(0)
            ->and($r->json('data.details.0.status'))->toBe('sin_calificacion')
            ->and($r->json('data.message'))->toContain('sin calificación');
    });

    test('el compañero con nota sí se evalúa normalmente', function () {
        Sanctum::actingAs($this->e->admin);

        $r = $this->getJson("/api/admin/students/{$this->e->companero->id}/promotion-eligibility")->assertOk();

        expect($r->json('data.details.0.status'))->toBe('aprobado');
    });

    test('no se puede promover al estudiante sin notas', function () {
        $siguienteGrado = \App\Models\Grade::factory()->create();
        $destino = Section::factory()->create(['grade_id' => $siguienteGrado->id]);
        Sanctum::actingAs($this->e->admin);

        $this->postJson("/api/admin/students/{$this->e->estudiante->id}/promote", [
            'target_section_id' => $destino->id,
            'move_type' => 'promote',
        ])->assertStatus(422);

        expect($this->e->estudiante->fresh()->section_id)->toBe($this->e->seccionA->id);
    });
});
