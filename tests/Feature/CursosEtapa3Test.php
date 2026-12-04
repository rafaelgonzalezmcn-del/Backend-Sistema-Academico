<?php

/**
 * Etapa 3 del rediseño "curso = materia + sección".
 *
 *  - Un curso cerrado es de solo lectura: nadie puede cambiar contenido,
 *    entregas ni notas (responde 409 con un mensaje claro).
 *  - Leer sigue funcionando: tareas, entregas, notas y acta.
 *  - El administrador puede reabrirlo indicando un motivo; queda registrado.
 *  - Cerrar a un solo estudiante ya no bloquea al resto de la sección.
 */

use App\Models\ActivityLog;
use App\Models\Curso;
use App\Models\Entrega;
use App\Models\StudentCourse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');

    $this->e = escenarioAcademico();
    $this->curso = Curso::where('subject_id', $this->e->materia->id)
        ->where('section_id', $this->e->seccionA->id)
        ->first();

    $this->e->parametro->update(['porcentaje' => 100]);
    $this->tarea = crearTarea($this->e, ['puntaje_maximo' => 10]);

    // El estudiante entregó y sacó 8/10; el compañero entregó sin nota todavía
    $this->entrega = Entrega::create([
        'tarea_id' => $this->tarea->id,
        'estudiante_id' => $this->e->estudiante->id,
        'fecha_entrega' => now(),
        'nota' => 8,
    ]);
    $this->entregaSinNota = Entrega::create([
        'tarea_id' => $this->tarea->id,
        'estudiante_id' => $this->e->companero->id,
        'fecha_entrega' => now(),
    ]);

    $this->urlCierre = "/api/subjects/{$this->e->materia->id}/sections/{$this->e->seccionA->id}/close";
});

/** Cierra el curso como su profesor. */
function cerrarCursoComoProfesor($test): void
{
    Sanctum::actingAs($test->e->profesor);
    $test->postJson($test->urlCierre, ['confirmar' => true])->assertOk();
}

/** Comprueba que la respuesta es el aviso de "curso cerrado". */
function esCursoCerrado($respuesta): void
{
    $respuesta->assertStatus(409);
    expect($respuesta->json('message'))->toContain('cerrado');
}

describe('Cerrar el curso', function () {

    test('marca el curso como cerrado y guarda la nota oficial de cada estudiante', function () {
        cerrarCursoComoProfesor($this);

        $curso = $this->curso->fresh();
        $delEstudiante = StudentCourse::where('student_id', $this->e->estudiante->id)->first();
        $delCompanero = StudentCourse::where('student_id', $this->e->companero->id)->first();

        expect($curso->estado)->toBe('cerrado')
            ->and($curso->closed_at)->not->toBeNull()
            ->and($curso->closed_by_user_id)->toBe($this->e->profesor->id)
            ->and((float) $delEstudiante->final_grade)->toBe(80.0)
            ->and($delEstudiante->status)->toBe('aprobado')
            ->and($delEstudiante->curso_id)->toBe($curso->id)
            ->and($delCompanero->status)->toBe('concluido'); // sin ninguna nota
    });

    test('el estado del curso se informa en la ruta de estado', function () {
        Sanctum::actingAs($this->e->profesor);
        $url = "/api/subjects/{$this->e->materia->id}/sections/{$this->e->seccionA->id}/status";

        $this->getJson($url)->assertOk()->assertJsonPath('data.is_closed', false);

        $this->postJson($this->urlCierre, ['confirmar' => true])->assertOk();

        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.is_closed', true)
            ->assertJsonPath('data.curso_id', $this->curso->id);
    });

    test('no se puede cerrar dos veces', function () {
        cerrarCursoComoProfesor($this);

        $this->postJson($this->urlCierre)->assertStatus(422);

        expect(StudentCourse::count())->toBe(2);
    });
});

describe('Un curso cerrado es de solo lectura', function () {

    beforeEach(fn () => cerrarCursoComoProfesor($this));

    test('el profesor no puede crear, editar ni borrar contenido', function () {
        Sanctum::actingAs($this->e->profesor);
        $e = $this->e;

        esCursoCerrado($this->postJson('/api/tareas', [
            'titulo' => 'Nueva', 'fecha_limite' => now()->addDay()->toDateTimeString(), 'modulo_id' => $e->modulo->id,
        ]));
        esCursoCerrado($this->putJson("/api/tareas/{$this->tarea->id}", ['titulo' => 'Cambiada']));
        esCursoCerrado($this->deleteJson("/api/tareas/{$this->tarea->id}"));

        esCursoCerrado($this->postJson('/api/modulos', ['nombre' => 'Módulo 2', 'materia_id' => $e->materia->id]));
        esCursoCerrado($this->putJson("/api/modulos/{$e->modulo->id}", ['nombre' => 'Otro nombre']));

        esCursoCerrado($this->post("/api/modulos/{$e->modulo->id}/materiales", [
            'archivo' => UploadedFile::fake()->create('guia.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json']));

        esCursoCerrado($this->postJson("/api/parciales/{$e->parcial->id}/parametros", ['nombre' => 'Proyecto']));
        esCursoCerrado($this->putJson("/api/parametros/{$e->parametro->id}", ['porcentaje' => 50]));
        esCursoCerrado($this->postJson("/api/modulos/{$e->modulo->id}/parciales/crear"));

        expect($this->tarea->fresh()->titulo)->toBe('Tarea de prueba')
            ->and((float) $e->parametro->fresh()->porcentaje)->toBe(100.0);
    });

    test('el profesor no puede calificar', function () {
        Sanctum::actingAs($this->e->profesor);

        esCursoCerrado($this->putJson("/api/entregas/calificar/{$this->entrega->id}", ['nota' => 10]));
        esCursoCerrado($this->postJson('/api/calificar-estudiante', [
            'tarea_id' => $this->tarea->id,
            'estudiante_id' => $this->e->companero->id,
            'nota' => 5,
        ]));

        expect((float) $this->entrega->fresh()->nota)->toBe(8.0)
            ->and($this->entregaSinNota->fresh()->nota)->toBeNull();
    });

    test('el estudiante no puede entregar ni borrar su entrega, pero sí verla', function () {
        Sanctum::actingAs($this->e->companero);

        esCursoCerrado($this->post("/api/entregas/{$this->tarea->id}", [
            'archivo' => UploadedFile::fake()->create('tarde.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json']));
        esCursoCerrado($this->deleteJson("/api/entregas/{$this->entregaSinNota->id}"));

        $this->getJson("/api/entregas/{$this->tarea->id}/mi-entrega")->assertOk();
        $this->getJson("/api/modulos/{$this->e->modulo->id}/tareas")->assertOk();
        $this->getJson("/api/modulos/{$this->e->modulo->id}/notas/mis-notas")->assertOk();

        expect(Entrega::find($this->entregaSinNota->id))->not->toBeNull();
    });

    test('el profesor sigue pudiendo consultar entregas, notas y el acta', function () {
        Sanctum::actingAs($this->e->profesor);

        $this->getJson("/api/entregas/{$this->tarea->id}")->assertOk();
        $this->getJson("/api/modulos/{$this->e->modulo->id}/notas/resumen")->assertOk();
        $this->get("/api/subjects/{$this->e->materia->id}/sections/{$this->e->seccionA->id}/acta?formato=pdf")->assertOk();
    });

    test('un profesor ajeno sigue recibiendo 403, no el aviso de curso cerrado', function () {
        Sanctum::actingAs($this->e->otroProfesor);

        $this->putJson("/api/tareas/{$this->tarea->id}", ['titulo' => 'Intruso'])->assertStatus(403);
    });

    test('el administrador también debe reabrir el curso antes de cambiar algo', function () {
        Sanctum::actingAs($this->e->admin);

        // El contenido del curso (módulos, materiales, tareas) es solo del profesor;
        // el admin supervisa. Calificar sí lo puede hacer, pero no en un curso cerrado.
        esCursoCerrado($this->putJson("/api/entregas/calificar/{$this->entrega->id}", ['nota' => 10]));
    });
});

describe('Reabrir un curso', function () {

    test('anula las notas oficiales, registra el motivo y permite corregir y volver a cerrar', function () {
        cerrarCursoComoProfesor($this);

        Sanctum::actingAs($this->e->admin);
        $this->postJson("/api/cursos/{$this->curso->id}/reabrir", [
            'motivo' => 'El profesor registró mal la nota de la tarea 1',
        ])->assertOk()->assertJsonPath('data.estado', 'abierto');

        $registro = StudentCourse::where('student_id', $this->e->estudiante->id)->first();
        expect($this->curso->fresh()->estado)->toBe('abierto')
            ->and($registro->status)->toBe('cursando')
            ->and($registro->final_grade)->toBeNull()
            ->and($registro->closed_at)->toBeNull();

        // Lo anulado y el motivo quedan en el registro de actividad
        $log = ActivityLog::where('description', 'curso.reopened')->first();
        $anulada = collect($log->changes['notas_anuladas'])->firstWhere('student_id', $this->e->estudiante->id);
        expect($log->changes['motivo'])->toBe('El profesor registró mal la nota de la tarea 1')
            ->and($log->user_id)->toBe($this->e->admin->id)
            ->and((float) $anulada['final_grade'])->toBe(80.0)
            ->and($anulada['status'])->toBe('aprobado');

        // El profesor corrige la nota y vuelve a cerrar
        Sanctum::actingAs($this->e->profesor);
        $this->putJson("/api/entregas/calificar/{$this->entrega->id}", ['nota' => 10])->assertOk();
        $this->postJson($this->urlCierre, ['confirmar' => true])->assertOk();

        $registro = StudentCourse::where('student_id', $this->e->estudiante->id)->get();
        expect($registro)->toHaveCount(1)
            ->and((float) $registro->first()->final_grade)->toBe(100.0)
            ->and($this->curso->fresh()->estado)->toBe('cerrado');
    });

    test('solo el administrador, con motivo, y solo si el curso está cerrado', function () {
        Sanctum::actingAs($this->e->admin);
        $this->postJson("/api/cursos/{$this->curso->id}/reabrir", ['motivo' => 'Corrección de notas pendientes'])
            ->assertStatus(422); // todavía abierto

        cerrarCursoComoProfesor($this);
        $this->postJson("/api/cursos/{$this->curso->id}/reabrir", ['motivo' => 'Quiero corregir'])
            ->assertStatus(403); // el profesor no puede

        Sanctum::actingAs($this->e->admin);
        $this->postJson("/api/cursos/{$this->curso->id}/reabrir", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('motivo');

        expect($this->curso->fresh()->estado)->toBe('cerrado');
    });

    test('no se puede reabrir si un estudiante del curso ya cambió de sección', function () {
        cerrarCursoComoProfesor($this);

        // El estudiante fue promovido / cambiado de paralelo
        $this->e->estudiante->update(['section_id' => $this->e->seccionB->id]);

        Sanctum::actingAs($this->e->admin);
        $r = $this->postJson("/api/cursos/{$this->curso->id}/reabrir", ['motivo' => 'Corrección de notas pendientes'])
            ->assertStatus(422);

        expect($r->json('message'))->toContain('ya no pertenecen')
            ->and($this->curso->fresh()->estado)->toBe('cerrado')
            ->and(StudentCourse::where('student_id', $this->e->estudiante->id)->value('status'))->toBe('aprobado');
    });
});

describe('Cierre de un solo estudiante', function () {

    test('cierra a ese estudiante sin bloquear al resto de la sección', function () {
        Sanctum::actingAs($this->e->profesor);

        $this->postJson("/api/students/{$this->e->estudiante->id}/subjects/{$this->e->materia->id}/sections/{$this->e->seccionA->id}/close")
            ->assertOk()
            ->assertJsonPath('data.status', 'aprobado');

        // El curso sigue abierto para los demás
        expect($this->curso->fresh()->estado)->toBe('abierto');
        $this->putJson("/api/entregas/calificar/{$this->entregaSinNota->id}", ['nota' => 6])->assertOk();

        $antes = StudentCourse::where('student_id', $this->e->estudiante->id)->first();

        // El cierre del curso completo funciona y respeta al ya cerrado
        $this->postJson($this->urlCierre, ['confirmar' => true])
            ->assertOk()
            ->assertJsonPath('data.processed_students', 1);

        $despues = StudentCourse::where('student_id', $this->e->estudiante->id)->first();
        expect($this->curso->fresh()->estado)->toBe('cerrado')
            ->and($despues->id)->toBe($antes->id)
            ->and((float) $despues->final_grade)->toBe(80.0)
            ->and((float) StudentCourse::where('student_id', $this->e->companero->id)->value('final_grade'))->toBe(60.0);
    });

    test('no se puede cerrar dos veces al mismo estudiante', function () {
        Sanctum::actingAs($this->e->profesor);
        $url = "/api/students/{$this->e->estudiante->id}/subjects/{$this->e->materia->id}/sections/{$this->e->seccionA->id}/close";

        $this->postJson($url)->assertOk();
        $this->postJson($url)->assertStatus(422);
    });

    test('rechaza a un estudiante que no es de la sección del curso', function () {
        Sanctum::actingAs($this->e->profesor);

        $this->postJson("/api/students/{$this->e->ajeno->id}/subjects/{$this->e->materia->id}/sections/{$this->e->seccionA->id}/close")
            ->assertStatus(422);

        expect(StudentCourse::count())->toBe(0);
    });

    test('un profesor ajeno no puede cerrar el curso ni a un estudiante', function () {
        Sanctum::actingAs($this->e->otroProfesor);

        $this->postJson($this->urlCierre)->assertStatus(403);
        $this->postJson("/api/students/{$this->e->estudiante->id}/subjects/{$this->e->materia->id}/sections/{$this->e->seccionA->id}/close")
            ->assertStatus(403);
    });
});
