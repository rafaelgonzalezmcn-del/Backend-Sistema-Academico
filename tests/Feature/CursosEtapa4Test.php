<?php

/**
 * Etapa 4 del rediseño "curso = materia + sección".
 *
 *  - Los módulos pertenecen a un curso: la base de datos lo exige y la
 *    columna modulos.materia_id ya no existe.
 *  - Rutas por curso: GET /cursos/{curso}, GET y POST /cursos/{curso}/modulos.
 *  - Las listas de cursos del profesor incluyen el id del curso.
 */

use App\Models\ClassSchedule;
use App\Models\Curso;
use App\Models\Modulo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->e = escenarioAcademico();

    // La misma materia en la sección B, con otro profesor
    ClassSchedule::factory()->create([
        'teacher_id' => $this->e->otroProfesor->id,
        'subject_id' => $this->e->materia->id,
        'section_id' => $this->e->seccionB->id,
        'start_time' => '10:00',
        'end_time' => '11:00',
    ]);
    $this->cursoB = Curso::where('subject_id', $this->e->materia->id)
        ->where('section_id', $this->e->seccionB->id)->first();
});

describe('Los módulos pertenecen a un curso', function () {

    test('la tabla de módulos ya no tiene materia_id', function () {
        expect(Schema::hasColumn('modulos', 'materia_id'))->toBeFalse()
            ->and(Schema::hasColumn('modulos', 'curso_id'))->toBeTrue();
    });

    test('la base de datos rechaza un módulo activo sin curso', function () {
        expect(fn () => DB::table('modulos')->insert([
            'nombre' => 'Sin curso', 'created_at' => now(), 'updated_at' => now(),
        ]))->toThrow(QueryException::class);
    });

    test('un módulo eliminado (borrado lógico) puede quedar sin curso', function () {
        DB::table('modulos')->insert([
            'nombre' => 'Viejo', 'deleted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        expect(Modulo::withTrashed()->where('nombre', 'Viejo')->exists())->toBeTrue();
    });

    test('la materia del módulo se obtiene desde su curso', function () {
        $modulo = $this->e->modulo->fresh();

        expect($modulo->materia_id)->toBe($this->e->materia->id)
            ->and($modulo->materia->id)->toBe($this->e->materia->id)
            ->and(Modulo::with('materia')->find($modulo->id)->materia->name)->toBe($this->e->materia->name);
    });
});

describe('GET /cursos/{curso}', function () {

    test('el profesor titular ve los datos del curso y puede gestionarlo', function () {
        Sanctum::actingAs($this->e->profesor);

        $this->getJson("/api/cursos/{$this->e->curso->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->e->curso->id)
            ->assertJsonPath('data.estado', 'abierto')
            ->assertJsonPath('data.materia.id', $this->e->materia->id)
            ->assertJsonPath('data.seccion.id', $this->e->seccionA->id)
            ->assertJsonPath('data.profesor.id', $this->e->profesor->id)
            ->assertJsonPath('data.puede_gestionar', true);
    });

    test('el estudiante de la sección lo ve, pero no puede gestionarlo', function () {
        Sanctum::actingAs($this->e->estudiante);

        $this->getJson("/api/cursos/{$this->e->curso->id}")
            ->assertOk()
            ->assertJsonPath('data.puede_gestionar', false);
    });

    test('un profesor de otro curso o un estudiante de otra sección reciben 403', function () {
        Sanctum::actingAs($this->e->otroProfesor);
        $this->getJson("/api/cursos/{$this->e->curso->id}")->assertStatus(403);

        Sanctum::actingAs($this->e->ajeno);
        $this->getJson("/api/cursos/{$this->e->curso->id}")->assertStatus(403);
    });

    test('un curso cerrado ya no se puede gestionar', function () {
        $this->e->curso->update(['estado' => 'cerrado', 'closed_at' => now()]);
        Sanctum::actingAs($this->e->profesor);

        $this->getJson("/api/cursos/{$this->e->curso->id}")
            ->assertOk()
            ->assertJsonPath('data.estado', 'cerrado')
            ->assertJsonPath('data.puede_gestionar', false);
    });
});

describe('Módulos por curso', function () {

    test('GET /cursos/{curso}/modulos devuelve solo los módulos de ese curso', function () {
        Modulo::create(['nombre' => 'Módulo de B', 'curso_id' => $this->cursoB->id]);

        Sanctum::actingAs($this->e->profesor);
        $r = $this->getJson("/api/cursos/{$this->e->curso->id}/modulos")->assertOk();

        expect(collect($r->json('data'))->pluck('id')->all())->toBe([$this->e->modulo->id])
            ->and($r->json('meta.curso.id'))->toBe($this->e->curso->id)
            ->and($r->json('meta.materia.id'))->toBe($this->e->materia->id);
    });

    test('un profesor de otro curso no puede ver ni crear módulos en él', function () {
        Sanctum::actingAs($this->e->otroProfesor);

        $this->getJson("/api/cursos/{$this->e->curso->id}/modulos")->assertStatus(403);
        $this->postJson("/api/cursos/{$this->e->curso->id}/modulos", ['nombre' => 'Intruso'])->assertStatus(403);

        expect(Modulo::where('nombre', 'Intruso')->exists())->toBeFalse();
    });

    test('POST /cursos/{curso}/modulos crea el módulo en ese curso sin pedir la materia', function () {
        Sanctum::actingAs($this->e->profesor);

        $r = $this->postJson("/api/cursos/{$this->e->curso->id}/modulos", ['nombre' => 'Unidad 2'])
            ->assertStatus(201);

        expect(Modulo::find($r->json('data.id'))->curso_id)->toBe($this->e->curso->id);
    });

    test('un estudiante no puede crear módulos', function () {
        Sanctum::actingAs($this->e->estudiante);

        $this->postJson("/api/cursos/{$this->e->curso->id}/modulos", ['nombre' => 'X'])->assertStatus(403);
    });
});

describe('Las listas de cursos incluyen el id del curso', function () {

    test('mis materias del profesor', function () {
        Sanctum::actingAs($this->e->profesor);

        $r = $this->getJson('/api/my-subjects')->assertOk();

        expect(collect($r->json('data'))->pluck('curso_id')->all())->toBe([$this->e->curso->id]);
    });

    test('estadísticas de cursos del profesor', function () {
        Sanctum::actingAs($this->e->profesor);

        $r = $this->getJson('/api/teacher/courses/stats')->assertOk();

        expect(collect($r->json('data.courses'))->pluck('curso_id')->all())->toBe([$this->e->curso->id]);
    });

    test('horarios', function () {
        Sanctum::actingAs($this->e->admin);

        $r = $this->getJson('/api/class-schedules')->assertOk();

        expect(collect($r->json('data'))->pluck('curso_id')->filter()->sort()->values()->all())
            ->toBe(collect([$this->e->curso->id, $this->cursoB->id])->sort()->values()->all());
    });
});

describe('Horarios completos por año (antes solo llegaban 15)', function () {

    test('con school_year_id se devuelven todos los horarios de ese año', function () {
        $seccion = $this->e->seccionA;
        $dias = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes'];

        // 20 horarios más del mismo profesor y curso en la sección A
        foreach (range(0, 19) as $i) {
            ClassSchedule::factory()->create([
                'teacher_id' => $this->e->profesor->id,
                'subject_id' => $this->e->materia->id,
                'section_id' => $seccion->id,
                'day' => $dias[$i % 5],
                'start_time' => sprintf('%02d:00', 11 + intdiv($i, 5)),
                'end_time' => sprintf('%02d:50', 11 + intdiv($i, 5)),
            ]);
        }

        Sanctum::actingAs($this->e->admin);

        $r = $this->getJson("/api/class-schedules?school_year_id={$seccion->school_year_id}")->assertOk();

        expect($r->json('data'))->toHaveCount(21)   // 1 del escenario + 20
            ->and($r->json('meta.total'))->toBe(21);

        // Sin filtro se mantiene la paginación
        $this->getJson('/api/class-schedules')->assertOk()->assertJsonPath('meta.per_page', 15);
    });
});
