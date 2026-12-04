<?php

/**
 * Correcciones de los hallazgos de gravedad baja del informe de pruebas
 * (4 de diciembre de 2026): B1 a B5.
 */

use App\Models\Grade;
use App\Models\Role;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('local');
    $this->e = escenarioAcademico();
});

function datosTareaB1(object $e, array $extra = []): array
{
    return array_merge([
        'titulo' => 'Tarea con fecha',
        'fecha_limite' => now()->addDays(2)->format('Y-m-d H:i:s'),
        'modulo_id' => $e->modulo->id,
        'puntaje_maximo' => 10,
        'parcial_id' => $e->parcial->id,
        'parametro_id' => $e->parametro->id,
    ], $extra);
}

describe('B1 - Fecha límite de las tareas', function () {

    test('no se puede crear una tarea con fecha límite en el pasado', function () {
        Sanctum::actingAs($this->e->profesor);

        $this->postJson('/api/tareas', datosTareaB1($this->e, ['fecha_limite' => '2020-01-01']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fecha_limite']);
    });

    test('no se puede crear una tarea que vence después del fin del año lectivo', function () {
        Sanctum::actingAs($this->e->profesor);

        $this->postJson('/api/tareas', datosTareaB1($this->e, ['fecha_limite' => '3000-01-01']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fecha_limite']);
    });

    test('una fecha dentro del año lectivo sí se acepta', function () {
        Sanctum::actingAs($this->e->profesor);

        $this->postJson('/api/tareas', datosTareaB1($this->e))->assertStatus(201);
    });

    test('se puede editar el título de una tarea vencida sin cambiar su fecha', function () {
        $vencida = crearTarea($this->e, ['fecha_limite' => now()->subDays(2)]);
        Sanctum::actingAs($this->e->profesor);

        $this->putJson("/api/tareas/{$vencida->id}", [
            'titulo' => 'Título corregido',
            'fecha_limite' => $vencida->fresh()->fecha_limite->format('Y-m-d H:i:s'),
        ])->assertOk();
    });

    test('al editar no se puede mover la fecha al pasado', function () {
        $tarea = crearTarea($this->e);
        Sanctum::actingAs($this->e->profesor);

        $this->putJson("/api/tareas/{$tarea->id}", ['fecha_limite' => '2020-01-01 10:00:00'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fecha_limite']);
    });
});

describe('B2 - Mensajes en español', function () {

    test('un acceso denegado por política responde en español', function () {
        $tarea = crearTarea($this->e);
        Sanctum::actingAs($this->e->ajeno);

        $r = $this->getJson("/api/tareas/{$tarea->id}")->assertStatus(403);
        expect($r->json('message'))->not->toBe('This action is unauthorized.')
            ->and($r->json('message'))->toBe('No tienes permiso para realizar esta acción');
    });

    test('el resumen de varios errores de validación está en español', function () {
        Sanctum::actingAs($this->e->profesor);

        $r = $this->postJson('/api/tareas', [])->assertStatus(422);
        expect($r->json('message'))->toContain('errores más)')
            ->and($r->json('message'))->not->toContain('more error');
    });
});

describe('B3 - Rechazos con 409 en lugar de 500', function () {

    test('crear un estudiante en una sección llena responde 409', function () {
        $llena = Section::factory()->create(['max_capacity' => 1]);
        User::factory()->estudiante()->create(['activo' => true, 'section_id' => $llena->id]);
        Sanctum::actingAs($this->e->admin);

        $this->postJson('/api/users', [
            'first_name' => 'Nuevo',
            'email' => 'nuevo@prueba.com',
            'password' => 'Prueba123',
            'role_id' => Role::where('name', 'estudiante')->value('id'),
            'section_id' => $llena->id,
        ])->assertStatus(409)->assertJsonPath('message', fn ($m) => str_contains($m, 'capacidad máxima'));
    });

    test('borrar un grado con secciones responde 409', function () {
        Sanctum::actingAs($this->e->admin);
        $grado = Grade::find($this->e->seccionA->grade_id);

        $this->deleteJson("/api/grades/{$grado->id}")->assertStatus(409);
        $this->assertDatabaseHas('grades', ['id' => $grado->id]);
    });

    test('borrar una materia con horarios responde 409 sin mostrar SQL', function () {
        Sanctum::actingAs($this->e->admin);

        $r = $this->deleteJson("/api/subjects/{$this->e->materia->id}")->assertStatus(409);
        expect($r->json('message'))->not->toContain('SQLSTATE');
        $this->assertDatabaseHas('subjects', ['id' => $this->e->materia->id]);
    });

    test('una materia sin horarios sí se puede borrar', function () {
        $libre = Subject::factory()->create();
        Sanctum::actingAs($this->e->admin);

        $this->deleteJson("/api/subjects/{$libre->id}")->assertOk();
    });
});

describe('B4 - Nombres sin HTML', function () {

    test('el admin crea un usuario con HTML en el nombre y se guarda limpio', function () {
        Sanctum::actingAs($this->e->admin);

        $this->postJson('/api/users', [
            'first_name' => '<img src=x onerror=alert(1)>Ana',
            'last_name' => '<b>Pérez</b>',
            'email' => 'ana@prueba.com',
            'password' => 'Prueba123',
            'role_id' => Role::where('name', 'profesor')->value('id'),
        ])->assertStatus(201);

        $this->assertDatabaseHas('users', ['email' => 'ana@prueba.com', 'first_name' => 'Ana', 'last_name' => 'Pérez']);
    });

    test('el usuario no puede guardar HTML en su propio nombre', function () {
        Sanctum::actingAs($this->e->estudiante);

        $this->putJson('/api/profile', [
            'first_name' => '<script>x()</script>Luis',
            'email' => $this->e->estudiante->email,
        ])->assertOk();

        expect($this->e->estudiante->fresh()->first_name)->toBe('x()Luis');
    });
});

test('los nombres de materias, grados y secciones también se guardan sin HTML', function () {
    Sanctum::actingAs($this->e->admin);

    $this->postJson('/api/subjects', ['name' => '<img src=x onerror=alert(1)>Física'])->assertStatus(201);
    $this->assertDatabaseHas('subjects', ['name' => 'Física']);

    $this->postJson('/api/grades', ['name' => '<b>Noveno</b>'])->assertStatus(201);
    $this->assertDatabaseHas('grades', ['name' => 'Noveno']);
});

describe('B5 - El admin supervisa, no edita el contenido del curso', function () {

    test('el admin no puede crear ni editar módulos', function () {
        Sanctum::actingAs($this->e->admin);

        $this->postJson("/api/cursos/{$this->e->curso->id}/modulos", ['nombre' => 'Del admin'])->assertStatus(403);
        $this->putJson("/api/modulos/{$this->e->modulo->id}", ['nombre' => 'Cambiado'])->assertStatus(403);
        $this->deleteJson("/api/modulos/{$this->e->modulo->id}")->assertStatus(403);
    });

    test('el admin sigue pudiendo ver los módulos del curso', function () {
        Sanctum::actingAs($this->e->admin);

        $this->getJson("/api/cursos/{$this->e->curso->id}/modulos")->assertOk();
    });

    test('el profesor del curso sigue creando módulos', function () {
        Sanctum::actingAs($this->e->profesor);

        $this->postJson("/api/cursos/{$this->e->curso->id}/modulos", ['nombre' => 'Semana 2'])->assertStatus(201);
    });
});
