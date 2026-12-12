<?php

/**
 * Correcciones de los hallazgos de gravedad media del informe de pruebas
 * (4 de diciembre de 2026). M4 resultó ser un falso positivo: las demás
 * sesiones ya se cerraban al cambiar la contraseña.
 */

use App\Models\ClassSchedule;
use App\Models\Entrega;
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

function nuevoUsuario(array $extra = []): array
{
    return array_merge([
        'first_name' => 'Nuevo',
        'email' => 'nuevo' . uniqid() . '@prueba.com',
        'password' => 'Prueba123',
        'role_id' => Role::where('name', 'profesor')->value('id'),
    ], $extra);
}

describe('M1 - Asignar sección respeta cupo y grado', function () {

    test('"force" ya no permite pasar el cupo de la sección', function () {
        $llena = Section::factory()->create([
            // Nombre fijo: el nombre al azar (A-D) a veces coincidía con el de otra
            // sección del mismo grado y año, y la base rechazaba la repetida
            'name' => 'Llena',
            'grade_id' => $this->e->seccionA->grade_id,
            'school_year_id' => $this->e->seccionA->school_year_id,
            'max_capacity' => 1,
        ]);
        User::factory()->estudiante()->create(['activo' => true, 'section_id' => $llena->id]);
        Sanctum::actingAs($this->e->admin);

        $this->patchJson("/api/users/{$this->e->estudiante->id}/assign-section", [
            'section_id' => $llena->id, 'force' => true,
        ])->assertStatus(409);

        expect($this->e->estudiante->fresh()->section_id)->toBe($this->e->seccionA->id);
    });

    test('no se puede cambiar de grado con un cambio de sección', function () {
        $otroGrado = Section::factory()->create(['school_year_id' => $this->e->seccionA->school_year_id]);
        Sanctum::actingAs($this->e->admin);

        $r = $this->patchJson("/api/users/{$this->e->estudiante->id}/assign-section", [
            'section_id' => $otroGrado->id, 'force' => true,
        ])->assertStatus(409);

        expect($r->json('message'))->toContain('Promociones');
    });

    test('sí se puede mover a otra sección del mismo grado y año', function () {
        $hermana = Section::factory()->create([
            // Nombre fijo: el nombre al azar (A-D) a veces coincidía con el de otra
            // sección del mismo grado y año, y la base rechazaba la repetida
            'name' => 'Hermana',
            'grade_id' => $this->e->seccionA->grade_id,
            'school_year_id' => $this->e->seccionA->school_year_id,
            'max_capacity' => 30,
        ]);
        Sanctum::actingAs($this->e->admin);

        $this->patchJson("/api/users/{$this->e->estudiante->id}/assign-section", [
            'section_id' => $hermana->id, 'force' => true,
        ])->assertOk();
    });

    test('la asignación masiva también respeta el cupo', function () {
        $chica = Section::factory()->create([
            // Nombre fijo: el nombre al azar (A-D) a veces coincidía con el de otra
            // sección del mismo grado y año, y la base rechazaba la repetida
            'name' => 'Chica',
            'grade_id' => $this->e->seccionA->grade_id,
            'school_year_id' => $this->e->seccionA->school_year_id,
            'max_capacity' => 1,
        ]);
        Sanctum::actingAs($this->e->admin);

        $r = $this->patchJson('/api/admin/users/batch-assign-section', [
            'user_ids' => [$this->e->estudiante->id, $this->e->companero->id],
            'section_id' => $chica->id,
            'force' => true,
        ])->assertOk();

        expect(User::where('section_id', $chica->id)->count())->toBe(1);
    });
});

describe('M2 - Aviso antes de cerrar un curso', function () {

    test('con tareas abiertas o estudiantes sin notas pide confirmación y no cierra', function () {
        crearTarea($this->e, ['fecha_limite' => now()->addDays(5)]);
        Sanctum::actingAs($this->e->profesor);

        $r = $this->postJson("/api/subjects/{$this->e->materia->id}/sections/{$this->e->seccionA->id}/close")
            ->assertStatus(409)
            ->assertJsonPath('data.requiere_confirmacion', true);

        expect($r->json('data.tareas_abiertas'))->toHaveCount(1)
            ->and($r->json('data.estudiantes_sin_notas'))->toHaveCount(2)
            ->and($this->e->curso->fresh()->estado)->toBe('abierto');
    });

    test('con confirmar: true se cierra igual', function () {
        crearTarea($this->e, ['fecha_limite' => now()->addDays(5)]);
        Sanctum::actingAs($this->e->profesor);

        $this->postJson("/api/subjects/{$this->e->materia->id}/sections/{$this->e->seccionA->id}/close", ['confirmar' => true])
            ->assertOk();

        expect($this->e->curso->fresh()->estado)->toBe('cerrado');
    });

    test('sin tareas abiertas y con todos calificados cierra sin preguntar', function () {
        $tarea = crearTarea($this->e, ['fecha_limite' => now()->subDay()]);
        foreach ([$this->e->estudiante, $this->e->companero] as $est) {
            Entrega::create(['tarea_id' => $tarea->id, 'estudiante_id' => $est->id, 'nota' => 8, 'fecha_entrega' => now()]);
        }
        Sanctum::actingAs($this->e->profesor);

        $this->postJson("/api/subjects/{$this->e->materia->id}/sections/{$this->e->seccionA->id}/close")->assertOk();
    });
});

describe('M3 - Correos sin importar mayúsculas', function () {

    test('un correo repetido en mayúsculas da 422, no 500', function () {
        Sanctum::actingAs($this->e->admin);

        $this->postJson('/api/users', [
            'first_name' => 'Dup',
            'email' => strtoupper($this->e->estudiante->email),
            'password' => 'Prueba123',
            'role_id' => Role::where('name', 'estudiante')->value('id'),
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
    });

    test('se puede iniciar sesión escribiendo el correo con mayúsculas', function () {
        $u = User::factory()->profesor()->create(['email' => 'mayus@prueba.com', 'password' => bcrypt('Clave1234'), 'activo' => true]);

        $this->postJson('/api/login', ['email' => 'MAYUS@Prueba.com', 'password' => 'Clave1234'])->assertOk();
    });
});

describe('M5 - Límite de inicio de sesión por correo', function () {

    test('5 intentos fallidos bloquean ese correo, pero no a otros usuarios de la misma IP', function () {
        $ok = User::factory()->profesor()->create(['email' => 'bueno@prueba.com', 'password' => bcrypt('Clave1234'), 'activo' => true]);

        foreach (range(1, 5) as $i) {
            $this->postJson('/api/login', ['email' => 'atacado@prueba.com', 'password' => 'mala12345']);
        }

        $this->postJson('/api/login', ['email' => 'atacado@prueba.com', 'password' => 'mala12345'])->assertStatus(429);
        $this->postJson('/api/login', ['email' => 'bueno@prueba.com', 'password' => 'Clave1234'])->assertOk();
    });
});

describe('M6 - Materias exigidas según la sección', function () {

    test('no se exige una materia que solo se dicta en otra sección del grado', function () {
        // Otra materia que solo se da en una sección hermana
        $hermana = Section::factory()->create([
            // Nombre fijo: el nombre al azar (A-D) a veces coincidía con el de otra
            // sección del mismo grado y año, y la base rechazaba la repetida
            'name' => 'Hermana2',
            'grade_id' => $this->e->seccionA->grade_id,
            'school_year_id' => $this->e->seccionA->school_year_id,
        ]);
        $soloHermana = Subject::factory()->create();
        ClassSchedule::factory()->create([
            'teacher_id' => $this->e->otroProfesor->id,
            'subject_id' => $soloHermana->id,
            'section_id' => $hermana->id,
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);
        $this->e->seccionA->schoolYear->update(['active' => true]);
        Sanctum::actingAs($this->e->admin);

        $r = $this->getJson("/api/admin/students/{$this->e->estudiante->id}/promotion-eligibility")->assertOk();
        $materias = collect($r->json('data.details'))->pluck('subject_id');

        expect($materias)->toContain($this->e->materia->id)
            ->and($materias)->not->toContain($soloHermana->id);
    });
});

describe('M7 - Cédula y contraseña', function () {

    test('se rechaza una identificación como "abc" o una cédula con dígito verificador incorrecto', function () {
        Sanctum::actingAs($this->e->admin);

        $this->postJson('/api/users', nuevoUsuario(['identification_number' => 'abc']))
            ->assertStatus(422)->assertJsonValidationErrors(['identification_number']);
        $this->postJson('/api/users', nuevoUsuario(['identification_number' => '1710034066']))
            ->assertStatus(422)->assertJsonValidationErrors(['identification_number']);
    });

    test('se acepta una cédula válida (también con guion) y un pasaporte', function () {
        Sanctum::actingAs($this->e->admin);

        $this->postJson('/api/users', nuevoUsuario(['identification_number' => '171003406-5']))->assertStatus(201);
        $this->assertDatabaseHas('users', ['identification_number' => '1710034065']);

        $this->postJson('/api/users', nuevoUsuario(['identification_number' => 'ab-998877']))->assertStatus(201);
        $this->assertDatabaseHas('users', ['identification_number' => 'AB998877']);
    });

    test('la contraseña necesita letras y números', function () {
        Sanctum::actingAs($this->e->admin);

        $this->postJson('/api/users', nuevoUsuario(['password' => '12345678']))
            ->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->postJson('/api/users', nuevoUsuario(['password' => 'abcdefgh']))
            ->assertStatus(422)->assertJsonValidationErrors(['password']);
    });
});
