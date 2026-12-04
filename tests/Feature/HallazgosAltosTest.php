<?php

/**
 * Correcciones de los hallazgos de gravedad alta del informe de pruebas
 * (4 de diciembre de 2026): A1 a A4. A5 (estudiantes ven datos de otros)
 * se dejó como está por decisión del autor: no se considera un error.
 */

use App\Models\SchoolYear;
use App\Models\StudentCourse;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('local');
    $this->e = escenarioAcademico();
});

function horario(object $e, string $inicio, string $fin, string $dia = 'Sábado'): array
{
    return [
        'teacher_id' => $e->profesor->id,
        'subject_id' => $e->materia->id,
        'section_id' => $e->seccionA->id,
        'day' => $dia,
        'start_time' => $inicio,
        'end_time' => $fin,
    ];
}

describe('A1 - Cambiar el año activo', function () {

    test('crear un año "activo" no desactiva el año en curso', function () {
        $actual = $this->e->seccionA->schoolYear;
        $actual->update(['active' => true]);
        Sanctum::actingAs($this->e->admin);

        $this->postJson('/api/school-years', [
            'name' => 'Año siguiente', 'start_date' => '2030-09-01', 'end_date' => '2031-07-01', 'active' => true,
        ])->assertStatus(201)->assertJsonPath('data.active', false);

        expect($actual->fresh()->active)->toBeTrue();
    });

    test('editar un año no cambia cuál está activo', function () {
        $actual = $this->e->seccionA->schoolYear;
        $actual->update(['active' => true]);
        $otro = SchoolYear::factory()->create(['active' => false]);
        Sanctum::actingAs($this->e->admin);

        $this->putJson("/api/school-years/{$otro->id}", ['active' => true])->assertOk();

        expect($actual->fresh()->active)->toBeTrue()
            ->and($otro->fresh()->active)->toBeFalse();
    });

    test('activar otro año con cursos sin cerrar pide confirmación', function () {
        $actual = $this->e->seccionA->schoolYear;
        $actual->update(['active' => true]);
        $otro = SchoolYear::factory()->create(['active' => false]);
        Sanctum::actingAs($this->e->admin);

        $this->putJson("/api/school-years/{$otro->id}/activate")
            ->assertStatus(409)
            ->assertJsonPath('data.requiere_confirmacion', true)
            ->assertJsonPath('data.cursos_abiertos', 1);
        expect($actual->fresh()->active)->toBeTrue();

        $this->putJson("/api/school-years/{$otro->id}/activate", ['confirmar' => true])->assertOk();
        expect($otro->fresh()->active)->toBeTrue()
            ->and($actual->fresh()->active)->toBeFalse();
    });
});

describe('A2 - Horas de los horarios', function () {

    test('9:00 a 10:00 se acepta (antes se rechazaba)', function () {
        Sanctum::actingAs($this->e->admin);
        $this->postJson('/api/class-schedules', horario($this->e, '9:00', '10:00'))->assertStatus(201);
    });

    test('10:00 a 9:30 se rechaza (antes se aceptaba)', function () {
        Sanctum::actingAs($this->e->admin);
        $this->postJson('/api/class-schedules', horario($this->e, '10:00', '9:30'))
            ->assertStatus(422)->assertJsonValidationErrors(['end_time']);
    });

    test('una hora inválida se rechaza sin llegar a la base de datos', function () {
        Sanctum::actingAs($this->e->admin);
        $r = $this->postJson('/api/class-schedules', horario($this->e, 'abc', 'xyz'))
            ->assertStatus(422)->assertJsonValidationErrors(['start_time', 'end_time']);
        expect($r->json('message'))->not->toContain('SQLSTATE');
    });

    test('al editar solo la hora de fin se compara con la hora de inicio guardada', function () {
        Sanctum::actingAs($this->e->admin);
        $id = $this->postJson('/api/class-schedules', horario($this->e, '13:00', '14:00'))->assertStatus(201)->json('data.id');

        $this->putJson("/api/class-schedules/{$id}", ['end_time' => '12:30'])->assertStatus(422);
    });
});

describe('A3 - Errores internos', function () {

    test('un error de base de datos no muestra la consulta SQL', function () {
        Sanctum::actingAs($this->e->admin);

        $r = $this->getJson('/api/users/99999999999999999999999')->assertStatus(500);

        expect($r->json('message'))->not->toContain('SQLSTATE')
            ->and($r->json('message'))->not->toContain('sistema_academico')
            ->and($r->json())->not->toHaveKey('trace');
    });
});

describe('A4 - Historial académico privado', function () {

    beforeEach(function () {
        StudentCourse::create([
            'student_id' => $this->e->estudiante->id,
            'subject_id' => $this->e->materia->id,
            'section_id' => $this->e->seccionA->id,
            'school_year_id' => $this->e->seccionA->school_year_id,
            'curso_id' => $this->e->curso->id,
            'status' => 'reprobado',
        ]);
    });

    test('un compañero no puede ver el historial (ni si reprobó)', function () {
        Sanctum::actingAs($this->e->companero);
        $this->getJson("/api/students/{$this->e->estudiante->id}/courses")->assertStatus(403);
    });

    test('el propio estudiante, su profesor y el admin sí lo ven', function () {
        foreach ([$this->e->estudiante, $this->e->profesor, $this->e->admin] as $usuario) {
            Sanctum::actingAs($usuario);
            $this->getJson("/api/students/{$this->e->estudiante->id}/courses")
                ->assertOk()
                ->assertJsonPath('data.0.status', 'reprobado');
        }
    });

    test('un profesor que no le enseña no lo ve', function () {
        Sanctum::actingAs($this->e->otroProfesor);
        $this->getJson("/api/students/{$this->e->estudiante->id}/courses")->assertStatus(403);
    });
});
