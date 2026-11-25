<?php

/**
 * Etapa 2 del rediseño "curso = materia + sección".
 *
 * La MISMA materia se dicta en dos secciones con profesores distintos.
 * Cada sección es un curso aparte: contenido, permisos, listas y notas
 * no se mezclan. Tampoco se mezclan las notas de un año con las del
 * siguiente.
 */

use App\Models\ClassSchedule;
use App\Models\Curso;
use App\Models\Entrega;
use App\Models\Modulo;
use App\Models\Parcial;
use App\Models\Section;
use App\Models\Tarea;
use App\Models\User;
use App\Services\CourseClosureService;
use App\Services\ParcialService;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    // Sección A: profesor + estudiante + companero.  Sección B: ajeno.
    $this->e = escenarioAcademico();
    $e = $this->e;

    // La misma materia también se dicta en la sección B, con OTRO profesor
    ClassSchedule::factory()->create([
        'teacher_id' => $e->otroProfesor->id,
        'subject_id' => $e->materia->id,
        'section_id' => $e->seccionB->id,
        'start_time' => '10:00',
        'end_time' => '11:00',
    ]);

    $this->cursoA = Curso::where('subject_id', $e->materia->id)->where('section_id', $e->seccionA->id)->first();
    $this->cursoB = Curso::where('subject_id', $e->materia->id)->where('section_id', $e->seccionB->id)->first();

    // Contenido propio del curso B
    $this->moduloB = Modulo::create([
        'nombre' => 'Módulo 1',
        'curso_id' => $this->cursoB->id,
    ]);
    app(ParcialService::class)->asegurarParciales($this->moduloB->id);
    $this->parcialB = Parcial::where('modulo_id', $this->moduloB->id)->where('numero', 1)->first();
    $this->parametroB = $this->parcialB->parametros()->where('tipo', 'tareas')->first();

    $this->tareaA = crearTarea($e, ['titulo' => 'Tarea de A']);
    $this->tareaB = Tarea::create([
        'titulo' => 'Tarea de B',
        'fecha_limite' => now()->addDays(3),
        'modulo_id' => $this->moduloB->id,
        'puntaje_maximo' => 10,
        'parcial_id' => $this->parcialB->id,
        'parametro_id' => $this->parametroB->id,
    ]);
});

describe('Cada sección tiene su propio curso', function () {

    test('el escenario crea dos cursos y cada módulo pertenece al suyo', function () {
        expect($this->cursoA->id)->not->toBe($this->cursoB->id)
            ->and($this->cursoA->teacher_id)->toBe($this->e->profesor->id)
            ->and($this->cursoB->teacher_id)->toBe($this->e->otroProfesor->id)
            ->and($this->e->modulo->fresh()->curso_id)->toBe($this->cursoA->id)
            ->and($this->moduloB->curso_id)->toBe($this->cursoB->id);
    });

    test('cada estudiante ve solo los módulos del curso de su sección', function () {
        Sanctum::actingAs($this->e->estudiante);
        $deA = $this->getJson("/api/materias/{$this->e->materia->id}/modulos")->assertOk();
        expect(collect($deA->json('data'))->pluck('id')->all())->toBe([$this->e->modulo->id]);

        Sanctum::actingAs($this->e->ajeno);
        $deB = $this->getJson("/api/materias/{$this->e->materia->id}/modulos")->assertOk();
        expect(collect($deB->json('data'))->pluck('id')->all())->toBe([$this->moduloB->id]);
    });

    test('cada profesor ve solo los módulos de su curso', function () {
        Sanctum::actingAs($this->e->profesor);
        $r = $this->getJson("/api/materias/{$this->e->materia->id}/modulos")->assertOk();

        expect(collect($r->json('data'))->pluck('id')->all())->toBe([$this->e->modulo->id])
            ->and($r->json('meta.curso.id'))->toBe($this->cursoA->id)
            ->and(collect($r->json('meta.sections'))->pluck('id')->all())->toBe([$this->e->seccionA->id]);
    });

    test('un profesor NO puede pedir los módulos de la sección de otro profesor', function () {
        Sanctum::actingAs($this->e->profesor);

        $this->getJson("/api/materias/{$this->e->materia->id}/modulos?section_id={$this->e->seccionB->id}")
            ->assertStatus(403);
    });

    test('dos cursos pueden tener un módulo con el mismo nombre, pero no se repite dentro de un curso', function () {
        Sanctum::actingAs($this->e->profesor);

        // "Módulo 1" ya existe en A → repetido
        $this->postJson('/api/modulos', ['nombre' => 'Módulo 1', 'materia_id' => $this->e->materia->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('nombre');

        // Un nombre nuevo se crea en el curso del profesor
        $r = $this->postJson('/api/modulos', ['nombre' => 'Módulo 2', 'materia_id' => $this->e->materia->id])
            ->assertStatus(201);

        expect(Modulo::find($r->json('data.id'))->curso_id)->toBe($this->cursoA->id);
    });
});

describe('Un profesor no entra al curso de otro aunque dicte la misma materia', function () {

    test('no ve las tareas ni las entregas del otro curso', function () {
        Sanctum::actingAs($this->e->otroProfesor);

        $this->getJson("/api/modulos/{$this->e->modulo->id}/tareas")->assertStatus(403);
        $this->getJson("/api/tareas/{$this->tareaA->id}")->assertStatus(403);
        $this->getJson("/api/entregas/{$this->tareaA->id}")->assertStatus(403);
        $this->getJson("/api/modulos/{$this->e->modulo->id}/notas/resumen")->assertStatus(403);
    });

    test('no puede crear tareas ni subir material en el otro curso', function () {
        Sanctum::actingAs($this->e->otroProfesor);

        $this->postJson('/api/tareas', [
            'titulo' => 'Intrusa',
            'fecha_limite' => now()->addDay()->toDateTimeString(),
            'modulo_id' => $this->e->modulo->id,
        ])->assertStatus(403);

        $this->putJson("/api/modulos/{$this->e->modulo->id}", ['nombre' => 'Cambiado'])->assertStatus(403);

        expect(Tarea::where('titulo', 'Intrusa')->exists())->toBeFalse();
    });

    test('no puede calificar a los estudiantes del otro curso', function () {
        $entrega = Entrega::create([
            'tarea_id' => $this->tareaA->id,
            'estudiante_id' => $this->e->estudiante->id,
            'fecha_entrega' => now(),
        ]);

        Sanctum::actingAs($this->e->otroProfesor);

        $this->putJson("/api/entregas/calificar/{$entrega->id}", ['nota' => 9])->assertStatus(403);

        $this->postJson('/api/calificar-estudiante', [
            'tarea_id' => $this->tareaA->id,
            'estudiante_id' => $this->e->estudiante->id,
            'nota' => 9,
        ])->assertStatus(403);

        expect($entrega->fresh()->nota)->toBeNull();
    });

    test('el profesor del curso no puede calificar en SU tarea a un estudiante de otra sección', function () {
        Sanctum::actingAs($this->e->profesor);

        $this->postJson('/api/calificar-estudiante', [
            'tarea_id' => $this->tareaA->id,
            'estudiante_id' => $this->e->ajeno->id,   // es de la sección B
            'nota' => 9,
        ])->assertStatus(422);

        expect(Entrega::count())->toBe(0);
    });

    test('un estudiante no puede entregar en la tarea de la otra sección', function () {
        Sanctum::actingAs($this->e->ajeno);

        $this->getJson("/api/tareas/{$this->tareaA->id}")->assertStatus(403);
        $this->getJson("/api/modulos/{$this->e->modulo->id}/notas/mis-notas")->assertStatus(403);
    });
});

describe('Las listas solo incluyen a los estudiantes del curso', function () {

    test('la lista de entregas de una tarea muestra solo a la sección del curso', function () {
        Sanctum::actingAs($this->e->profesor);

        $r = $this->getJson("/api/entregas/{$this->tareaA->id}")->assertOk();
        $ids = collect($r->json('data'))->pluck('estudiante.id')->sort()->values()->all();

        expect($ids)->toBe(collect([$this->e->estudiante->id, $this->e->companero->id])->sort()->values()->all())
            ->and($r->json('meta.resumen.total_estudiantes'))->toBe(2);
    });

    test('el resumen de notas muestra solo a la sección del curso', function () {
        Sanctum::actingAs($this->e->otroProfesor);

        $r = $this->getJson("/api/modulos/{$this->moduloB->id}/notas/resumen")->assertOk();

        expect(collect($r->json('data'))->pluck('estudiante.id')->all())->toBe([$this->e->ajeno->id]);
    });

    test('participantes: un profesor no puede listar la sección de otro', function () {
        Sanctum::actingAs($this->e->profesor);

        $r = $this->getJson("/api/subjects/{$this->e->materia->id}/participantes?section_id={$this->e->seccionB->id}")
            ->assertOk();

        $estudiantes = collect($r->json('data'))->where('rol', 'estudiante');

        expect($estudiantes)->toHaveCount(0);
    });
});

describe('Las notas no se mezclan entre cursos ni entre años', function () {

    test('la nota final de un estudiante solo cuenta las tareas de su curso', function () {
        // Parámetro "tareas" al 100 % en ambos cursos
        $this->e->parametro->update(['porcentaje' => 100]);
        $this->parametroB->update(['porcentaje' => 100]);

        Entrega::create(['tarea_id' => $this->tareaA->id, 'estudiante_id' => $this->e->estudiante->id, 'fecha_entrega' => now(), 'nota' => 8]);
        Entrega::create(['tarea_id' => $this->tareaB->id, 'estudiante_id' => $this->e->ajeno->id, 'fecha_entrega' => now(), 'nota' => 4]);

        $cierre = app(CourseClosureService::class);

        $deA = $cierre->calculateFinalGrade($this->e->estudiante->id, $this->e->materia->id);
        $deB = $cierre->calculateFinalGrade($this->e->ajeno->id, $this->e->materia->id);

        // Cada uno sobre el único parcial con tareas de SU curso (100 puntos)
        expect($deA['total_possible'])->toBe(100.0)
            ->and($deA['percentage'])->toBe(80.0)
            ->and($deB['total_possible'])->toBe(100.0)
            ->and($deB['percentage'])->toBe(40.0);
    });

    test('al pasar de año, las notas del curso anterior no entran en el curso nuevo', function () {
        $this->e->parametro->update(['porcentaje' => 100]);
        Entrega::create(['tarea_id' => $this->tareaA->id, 'estudiante_id' => $this->e->estudiante->id, 'fecha_entrega' => now(), 'nota' => 8]);

        // Año siguiente: nueva sección, misma materia, curso nuevo
        $seccionNueva = Section::factory()->create();
        ClassSchedule::factory()->create([
            'teacher_id' => $this->e->profesor->id,
            'subject_id' => $this->e->materia->id,
            'section_id' => $seccionNueva->id,
            'start_time' => '12:00',
            'end_time' => '13:00',
        ]);
        $cursoNuevo = Curso::where('subject_id', $this->e->materia->id)->where('section_id', $seccionNueva->id)->first();

        // El estudiante es promovido a la nueva sección
        $this->e->estudiante->update(['section_id' => $seccionNueva->id]);

        $cierre = app(CourseClosureService::class);

        // En el curso nuevo todavía no tiene ninguna nota
        expect($cierre->calculateFinalGrade($this->e->estudiante->id, $this->e->materia->id))->toBeNull()
            ->and($cierre->calculateFinalGrade($this->e->estudiante->id, $this->e->materia->id, $cursoNuevo))->toBeNull();

        // Su nota del curso anterior sigue existiendo para el historial
        $anterior = $cierre->calculateFinalGrade($this->e->estudiante->id, $this->e->materia->id, $this->cursoA);
        expect($anterior['percentage'])->toBe(80.0);

        // Y ya no ve las tareas del curso anterior
        Sanctum::actingAs($this->e->estudiante->fresh());
        $this->getJson("/api/tareas/{$this->tareaA->id}")->assertStatus(403);
        $r = $this->getJson("/api/materias/{$this->e->materia->id}/modulos")->assertOk();
        expect($r->json('data'))->toBe([])
            ->and($r->json('meta.curso.id'))->toBe($cursoNuevo->id);
    });
});

describe('Un profesor por curso', function () {

    test('no se puede agregar un horario del mismo curso con otro profesor', function () {
        Sanctum::actingAs($this->e->admin);

        $this->postJson('/api/class-schedules', [
            'teacher_id' => $this->e->otroProfesor->id,   // el curso A es de "profesor"
            'subject_id' => $this->e->materia->id,
            'section_id' => $this->e->seccionA->id,
            'day' => 'Viernes',
            'start_time' => '14:00',
            'end_time' => '15:00',
        ])->assertStatus(422);

        expect(ClassSchedule::where('curso_id', $this->cursoA->id)->count())->toBe(1);
    });

    test('el mismo profesor sí puede agregar más horarios a su curso', function () {
        Sanctum::actingAs($this->e->admin);

        $this->postJson('/api/class-schedules', [
            'teacher_id' => $this->e->profesor->id,
            'subject_id' => $this->e->materia->id,
            'section_id' => $this->e->seccionA->id,
            'day' => 'Viernes',
            'start_time' => '14:00',
            'end_time' => '15:00',
        ])->assertStatus(201);

        expect(ClassSchedule::where('curso_id', $this->cursoA->id)->count())->toBe(2);
    });

    test('el admin reemplaza al profesor del curso y de todos sus horarios', function () {
        $nuevo = User::factory()->profesor()->create(['activo' => true]);

        Sanctum::actingAs($this->e->admin);

        $this->putJson("/api/cursos/{$this->cursoA->id}/profesor", ['teacher_id' => $nuevo->id])
            ->assertOk()
            ->assertJsonPath('data.teacher.id', $nuevo->id);

        expect($this->cursoA->fresh()->teacher_id)->toBe($nuevo->id)
            ->and(ClassSchedule::where('curso_id', $this->cursoA->id)->pluck('teacher_id')->unique()->all())->toBe([$nuevo->id]);

        // El profesor anterior pierde el acceso; el nuevo lo gana
        Sanctum::actingAs($this->e->profesor);
        $this->getJson("/api/tareas/{$this->tareaA->id}")->assertStatus(403);

        Sanctum::actingAs($nuevo);
        $this->getJson("/api/tareas/{$this->tareaA->id}")->assertOk();
    });

    test('solo el admin puede cambiar el profesor de un curso, y debe ser un profesor', function () {
        Sanctum::actingAs($this->e->profesor);
        $this->putJson("/api/cursos/{$this->cursoA->id}/profesor", ['teacher_id' => $this->e->otroProfesor->id])
            ->assertStatus(403);

        Sanctum::actingAs($this->e->admin);
        $this->putJson("/api/cursos/{$this->cursoA->id}/profesor", ['teacher_id' => $this->e->estudiante->id])
            ->assertStatus(422);

        expect($this->cursoA->fresh()->teacher_id)->toBe($this->e->profesor->id);
    });
});
