<?php

/**
 * Etapa 1 del rediseño "curso = materia + sección".
 *
 * Comprueba que:
 *  - al crear horarios aparece el curso correspondiente;
 *  - la misma materia en dos secciones son dos cursos distintos;
 *  - la migración de datos enlaza correctamente lo que ya existía.
 */

use App\Models\ClassSchedule;
use App\Models\Curso;
use App\Models\Modulo;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\StudentCourse;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Ejecuta de nuevo la migración que enlaza los datos existentes. */
function ejecutarVinculacionDeCursos(): void
{
    $migracion = require database_path('migrations/2026_11_12_000002_vincular_datos_existentes_a_cursos.php');

    ob_start();          // la migración imprime un resumen; aquí no interesa
    $migracion->up();
    ob_end_clean();
}

/** Inserta un horario directo en la tabla, como lo haría un seeder antiguo (sin curso). */
function horarioSinCurso(int $profesorId, int $materiaId, int $seccionId, string $dia = 'Lunes'): int
{
    return DB::table('class_schedules')->insertGetId([
        'teacher_id' => $profesorId,
        'subject_id' => $materiaId,
        'section_id' => $seccionId,
        'day' => $dia,
        'start_time' => '08:00',
        'end_time' => '09:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

// ─────────────────────────────────────────────────────────────
// Creación automática del curso al guardar horarios
// ─────────────────────────────────────────────────────────────

test('crear un horario crea su curso con el profesor como titular', function () {
    $horario = ClassSchedule::factory()->create();

    $curso = Curso::first();

    expect(Curso::count())->toBe(1)
        ->and($curso->subject_id)->toBe($horario->subject_id)
        ->and($curso->section_id)->toBe($horario->section_id)
        ->and($curso->teacher_id)->toBe($horario->teacher_id)
        ->and($curso->estado)->toBe('abierto')
        ->and($horario->fresh()->curso_id)->toBe($curso->id);
});

test('varios horarios de la misma materia y sección comparten un solo curso', function () {
    $primero = ClassSchedule::factory()->forDay('Lunes')->create();

    $segundo = ClassSchedule::factory()->forDay('Martes')->create([
        'teacher_id' => $primero->teacher_id,
        'subject_id' => $primero->subject_id,
        'section_id' => $primero->section_id,
    ]);

    expect(Curso::count())->toBe(1)
        ->and($segundo->curso_id)->toBe($primero->curso_id);
});

test('la misma materia en dos secciones son dos cursos distintos', function () {
    $materia = Subject::factory()->create();

    $enA = ClassSchedule::factory()->create(['subject_id' => $materia->id]);
    $enB = ClassSchedule::factory()->create(['subject_id' => $materia->id]);

    expect(Curso::where('subject_id', $materia->id)->count())->toBe(2)
        ->and($enA->curso_id)->not->toBe($enB->curso_id);
});

test('si un horario cambia de sección pasa al curso de la nueva sección', function () {
    $horario = ClassSchedule::factory()->create();
    $cursoOriginal = $horario->curso_id;

    $otraSeccion = Section::factory()->create();
    $horario->update(['section_id' => $otraSeccion->id]);

    $cursoNuevo = Curso::where('subject_id', $horario->subject_id)
        ->where('section_id', $otraSeccion->id)
        ->first();

    expect($cursoNuevo)->not->toBeNull()
        ->and($horario->fresh()->curso_id)->toBe($cursoNuevo->id)
        ->and($cursoNuevo->id)->not->toBe($cursoOriginal);
});

test('la base de datos no permite dos cursos de la misma materia en la misma sección', function () {
    $curso = Curso::factory()->create();

    expect(fn () => Curso::factory()->create([
        'subject_id' => $curso->subject_id,
        'section_id' => $curso->section_id,
    ]))->toThrow(\Illuminate\Database\QueryException::class);
});

test('la base de datos rechaza un estado de curso desconocido', function () {
    expect(fn () => Curso::factory()->create(['estado' => 'inventado']))
        ->toThrow(\Illuminate\Database\QueryException::class);
});

// ─────────────────────────────────────────────────────────────
// Módulos e historial
// ─────────────────────────────────────────────────────────────



test('un registro del historial queda enlazado a su curso', function () {
    $horario = ClassSchedule::factory()->create();
    $seccion = Section::find($horario->section_id);

    $registro = StudentCourse::factory()->create([
        'subject_id' => $horario->subject_id,
        'section_id' => $horario->section_id,
        'school_year_id' => $seccion->school_year_id,
    ]);

    expect($registro->curso_id)->toBe($horario->curso_id);
});

// ─────────────────────────────────────────────────────────────
// Migración de datos que ya existían
// ─────────────────────────────────────────────────────────────

test('la migración crea un curso por cada materia y sección con horarios y los enlaza', function () {
    $profesor = User::factory()->profesor()->create();
    $materia = Subject::factory()->create();
    $seccionA = Section::factory()->create();
    $seccionB = Section::factory()->create();

    $h1 = horarioSinCurso($profesor->id, $materia->id, $seccionA->id, 'Lunes');
    $h2 = horarioSinCurso($profesor->id, $materia->id, $seccionA->id, 'Martes');
    $h3 = horarioSinCurso($profesor->id, $materia->id, $seccionB->id, 'Lunes');

    expect(Curso::count())->toBe(0);

    ejecutarVinculacionDeCursos();

    $cursoA = Curso::where('section_id', $seccionA->id)->first();
    $cursoB = Curso::where('section_id', $seccionB->id)->first();

    expect(Curso::count())->toBe(2)
        ->and($cursoA->teacher_id)->toBe($profesor->id)
        ->and(DB::table('class_schedules')->where('id', $h1)->value('curso_id'))->toBe($cursoA->id)
        ->and(DB::table('class_schedules')->where('id', $h2)->value('curso_id'))->toBe($cursoA->id)
        ->and(DB::table('class_schedules')->where('id', $h3)->value('curso_id'))->toBe($cursoB->id);
});


test('la migración marca como cerrado el curso que ya tiene acta y enlaza el historial', function () {
    $profesor = User::factory()->profesor()->create();
    $estudiante = User::factory()->estudiante()->create();
    $materia = Subject::factory()->create();
    $seccion = Section::factory()->create();

    horarioSinCurso($profesor->id, $materia->id, $seccion->id);

    $registro = DB::table('student_courses')->insertGetId([
        'student_id' => $estudiante->id,
        'subject_id' => $materia->id,
        'section_id' => $seccion->id,
        'school_year_id' => $seccion->school_year_id,
        'profesor_id' => $profesor->id,
        'final_grade' => 85,
        'status' => 'aprobado',
        'closed_at' => '2026-07-01',
        'closed_by_user_id' => $profesor->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    ejecutarVinculacionDeCursos();

    $curso = Curso::first();

    expect($curso->estado)->toBe('cerrado')
        ->and($curso->closed_at)->not->toBeNull()
        ->and($curso->closed_by_user_id)->toBe($profesor->id)
        ->and(DB::table('student_courses')->where('id', $registro)->value('curso_id'))->toBe($curso->id);
});

test('la migración crea el curso de un año anterior que solo existe en el historial', function () {
    $estudiante = User::factory()->estudiante()->create();
    $materia = Subject::factory()->create();
    $seccionAntigua = Section::factory()->create();

    DB::table('student_courses')->insert([
        'student_id' => $estudiante->id,
        'subject_id' => $materia->id,
        'section_id' => $seccionAntigua->id,
        'school_year_id' => $seccionAntigua->school_year_id,
        'status' => 'reprobado',
        'closed_at' => '2025-07-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    ejecutarVinculacionDeCursos();

    $curso = Curso::where('subject_id', $materia->id)->where('section_id', $seccionAntigua->id)->first();

    expect($curso)->not->toBeNull()
        ->and($curso->estado)->toBe('cerrado');
});

test('ejecutar la migración dos veces no duplica cursos ni cambia enlaces', function () {
    $profesor = User::factory()->profesor()->create();
    $materia = Subject::factory()->create();
    $seccion = Section::factory()->create();
    $horario = horarioSinCurso($profesor->id, $materia->id, $seccion->id);

    ejecutarVinculacionDeCursos();
    $cursoId = DB::table('class_schedules')->where('id', $horario)->value('curso_id');

    ejecutarVinculacionDeCursos();

    expect(Curso::count())->toBe(1)
        ->and(DB::table('class_schedules')->where('id', $horario)->value('curso_id'))->toBe($cursoId);
});
