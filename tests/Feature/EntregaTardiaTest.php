<?php

/**
 * Entregas después de la fecha límite: el profesor decide por tarea si las acepta.
 * Las que se aceptan quedan marcadas con su retraso.
 */

use App\Models\Entrega;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('local');
    $this->e = escenarioAcademico();
});

function entregarArchivo($test, $usuario, $tarea)
{
    Sanctum::actingAs($usuario);

    return $test->post("/api/entregas/{$tarea->id}", [
        'archivo' => UploadedFile::fake()->create('trabajo.pdf', 100, 'application/pdf'),
    ], ['Accept' => 'application/json']);
}

test('una tarea nueva no acepta entregas tardías si el profesor no lo marca', function () {
    Sanctum::actingAs($this->e->profesor);

    $id = $this->postJson('/api/tareas', [
        'titulo' => 'Sin tardías',
        'fecha_limite' => now()->addDay()->format('Y-m-d H:i:s'),
        'modulo_id' => $this->e->modulo->id,
    ])->assertStatus(201)->json('data.id');

    $this->assertDatabaseHas('tareas', ['id' => $id, 'permite_entrega_tardia' => false]);
});

test('el profesor puede marcar y desmarcar "acepta entregas tardías"', function () {
    Sanctum::actingAs($this->e->profesor);

    $id = $this->postJson('/api/tareas', [
        'titulo' => 'Con tardías',
        'fecha_limite' => now()->addDay()->format('Y-m-d H:i:s'),
        'modulo_id' => $this->e->modulo->id,
        'permite_entrega_tardia' => '1',
    ])->assertStatus(201)->assertJsonPath('data.permite_entrega_tardia', true)->json('data.id');

    $this->putJson("/api/tareas/{$id}", ['permite_entrega_tardia' => false])->assertOk();
    $this->assertDatabaseHas('tareas', ['id' => $id, 'permite_entrega_tardia' => false]);
});

test('después de la fecha límite se rechaza la entrega si la tarea no acepta tardías', function () {
    $vencida = crearTarea($this->e, ['fecha_limite' => now()->subHour(), 'permite_entrega_tardia' => false]);

    entregarArchivo($this, $this->e->estudiante, $vencida)
        ->assertStatus(422)
        ->assertJsonPath('message', fn ($m) => str_contains($m, 'no acepta entregas tardías'));

    expect(Entrega::count())->toBe(0);
    expect(Storage::disk('local')->allFiles('entregas'))->toBeEmpty();
});

test('antes de la fecha límite se entrega aunque la tarea no acepte tardías', function () {
    $tarea = crearTarea($this->e, ['fecha_limite' => now()->addHour(), 'permite_entrega_tardia' => false]);

    entregarArchivo($this, $this->e->estudiante, $tarea)->assertStatus(201);
});

test('una entrega tardía aceptada queda marcada con sus minutos de retraso', function () {
    $vencida = crearTarea($this->e, ['fecha_limite' => now()->subMinutes(90), 'permite_entrega_tardia' => true]);

    $r = entregarArchivo($this, $this->e->estudiante, $vencida)->assertStatus(201);
    expect($r->json('data.minutos_retraso'))->toBeGreaterThanOrEqual(90);

    // El profesor ve el retraso en la lista de entregas
    Sanctum::actingAs($this->e->profesor);
    $lista = $this->getJson("/api/entregas/{$vencida->id}")->assertOk()->json('data');
    $fila = collect($lista)->firstWhere('estudiante.id', $this->e->estudiante->id);
    expect($fila['entrega']['minutos_retraso'])->toBeGreaterThanOrEqual(90);
});

test('una entrega a tiempo tiene 0 minutos de retraso', function () {
    $tarea = crearTarea($this->e, ['fecha_limite' => now()->addDay()]);

    $r = entregarArchivo($this, $this->e->estudiante, $tarea)->assertStatus(201);
    expect($r->json('data.minutos_retraso'))->toBe(0);
});

test('el profesor puede calificar directamente aunque la tarea no acepte tardías', function () {
    $vencida = crearTarea($this->e, ['fecha_limite' => now()->subDay(), 'permite_entrega_tardia' => false]);
    Sanctum::actingAs($this->e->profesor);

    $this->postJson('/api/calificar-estudiante', [
        'tarea_id' => $vencida->id,
        'estudiante_id' => $this->e->estudiante->id,
        'nota' => 5,
    ])->assertOk();
});
