<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 1 del rediseño "curso = materia + sección": datos existentes.
 *
 * Crea los cursos a partir de lo que ya hay en la base y enlaza los
 * registros actuales. No borra nada y se puede ejecutar más de una vez
 * sin duplicar (cada paso solo toca lo que aún no está enlazado).
 *
 * Pasos:
 *   1. Un curso por cada materia + sección que tenga horarios.
 *   2. Un curso por cada materia + sección que solo exista en el historial
 *      (cursos de años anteriores cuyos horarios ya se eliminaron).
 *   3. Marcar como cerrados los cursos que ya tienen acta en el historial.
 *   4. Enlazar horarios e historial con su curso.
 *   5. Enlazar los módulos de las materias que tienen UN solo curso.
 *
 * Los módulos de materias con VARIOS cursos quedan pendientes (curso_id
 * vacío): hay que repartirlos entre los cursos y eso se hace en la etapa
 * siguiente, junto con el cambio de permisos. Mientras tanto el sistema
 * sigue funcionando igual que antes.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Cursos desde los horarios vigentes.
        //    El titular es el profesor del primer horario registrado.
        $desdeHorarios = DB::affectingStatement("
            INSERT INTO cursos (subject_id, section_id, teacher_id, estado, created_at, updated_at)
            SELECT DISTINCT ON (cs.subject_id, cs.section_id)
                   cs.subject_id, cs.section_id, cs.teacher_id, 'abierto', now(), now()
            FROM class_schedules cs
            WHERE cs.deleted_at IS NULL
            ORDER BY cs.subject_id, cs.section_id, cs.id
            ON CONFLICT (subject_id, section_id) DO NOTHING
        ");

        // 2. Cursos que solo existen en el historial académico.
        $desdeHistorial = DB::affectingStatement("
            INSERT INTO cursos (subject_id, section_id, teacher_id, estado, created_at, updated_at)
            SELECT sc.subject_id, sc.section_id, MAX(sc.profesor_id), 'abierto', now(), now()
            FROM student_courses sc
            GROUP BY sc.subject_id, sc.section_id
            ON CONFLICT (subject_id, section_id) DO NOTHING
        ");

        // 3. Un curso está cerrado si ya tiene registros de cierre.
        $cerrados = DB::affectingStatement("
            UPDATE cursos c
            SET estado = 'cerrado',
                closed_at = x.closed_at,
                closed_by_user_id = x.closed_by
            FROM (
                SELECT subject_id, section_id,
                       MAX(closed_at) AS closed_at,
                       MAX(closed_by_user_id) AS closed_by
                FROM student_courses
                WHERE status <> 'cursando'
                GROUP BY subject_id, section_id
            ) x
            WHERE c.subject_id = x.subject_id
              AND c.section_id = x.section_id
              AND c.estado = 'abierto'
        ");

        // 4. Enlazar horarios e historial.
        $horarios = DB::affectingStatement("
            UPDATE class_schedules cs
            SET curso_id = c.id
            FROM cursos c
            WHERE c.subject_id = cs.subject_id
              AND c.section_id = cs.section_id
              AND cs.curso_id IS NULL
        ");

        $historial = DB::affectingStatement("
            UPDATE student_courses sc
            SET curso_id = c.id
            FROM cursos c
            WHERE c.subject_id = sc.subject_id
              AND c.section_id = sc.section_id
              AND sc.curso_id IS NULL
        ");

        // 5. Módulos de materias con un único curso: el destino es obvio.
        //    (Desde la etapa 4 la columna materia_id ya no existe: todos los
        //    módulos tienen curso y este paso no hace falta.)
        $modulos = !Schema::hasColumn('modulos', 'materia_id') ? 0 : DB::affectingStatement("
            UPDATE modulos m
            SET curso_id = u.curso_id
            FROM (
                SELECT subject_id, MIN(id) AS curso_id
                FROM cursos
                GROUP BY subject_id
                HAVING COUNT(*) = 1
            ) u
            WHERE m.materia_id = u.subject_id
              AND m.curso_id IS NULL
        ");

        // Resumen para quien ejecuta "php artisan migrate"
        $modulosPendientes = DB::table('modulos')->whereNull('curso_id')->whereNull('deleted_at')->count();

        $variosProfesores = DB::select("
            SELECT COUNT(*) AS total FROM (
                SELECT subject_id, section_id
                FROM class_schedules
                WHERE deleted_at IS NULL
                GROUP BY subject_id, section_id
                HAVING COUNT(DISTINCT teacher_id) > 1
            ) t
        ")[0]->total;

        echo PHP_EOL;
        echo "Cursos creados desde horarios:        {$desdeHorarios}" . PHP_EOL;
        echo "Cursos creados desde el historial:    {$desdeHistorial}" . PHP_EOL;
        echo "Cursos marcados como cerrados:        {$cerrados}" . PHP_EOL;
        echo "Horarios enlazados a su curso:        {$horarios}" . PHP_EOL;
        echo "Registros de historial enlazados:     {$historial}" . PHP_EOL;
        echo "Módulos enlazados a su curso:         {$modulos}" . PHP_EOL;
        echo "Módulos pendientes (materia en varios cursos): {$modulosPendientes}" . PHP_EOL;
        echo "Cursos con más de un profesor en sus horarios: {$variosProfesores}" . PHP_EOL;
    }

    public function down(): void
    {
        // Deshace solo los enlaces; la tabla cursos la elimina la migración anterior.
        DB::table('modulos')->update(['curso_id' => null]);
        DB::table('student_courses')->update(['curso_id' => null]);
        DB::table('class_schedules')->update(['curso_id' => null]);
        DB::table('cursos')->delete();
    }
};
