<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 4 del rediseño "curso = materia + sección".
 *
 * Los módulos ya no pertenecen a una materia sino a un curso. Esta
 * migración termina la transición:
 *
 *   1. Exige en la base de datos que todo módulo ACTIVO tenga curso.
 *      (Los módulos eliminados con borrado lógico quedan exentos.)
 *   2. Elimina la columna modulos.materia_id: la materia se obtiene
 *      siempre desde el curso, así no pueden contradecirse.
 *
 * Si queda algún módulo activo sin curso, la migración se detiene SIN
 * cambiar nada y explica qué hacer.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sinCurso = DB::table('modulos')
            ->whereNull('curso_id')
            ->whereNull('deleted_at')
            ->get(['id', 'nombre']);

        if ($sinCurso->isNotEmpty()) {
            $lista = $sinCurso->map(fn ($m) => "#{$m->id} {$m->nombre}")->implode(', ');

            throw new RuntimeException(
                "Hay {$sinCurso->count()} módulo(s) activos sin curso: {$lista}. "
                . 'Ejecuta "php artisan cursos:sincronizar" y vuelve a migrar. Si siguen sin curso, '
                . 'su materia no tiene horarios: crea un horario para esa materia o elimina esos módulos.'
            );
        }

        $eliminadosSinCurso = DB::table('modulos')->whereNull('curso_id')->whereNotNull('deleted_at')->count();

        DB::statement('
            ALTER TABLE modulos
            ADD CONSTRAINT modulos_activos_con_curso
            CHECK (curso_id IS NOT NULL OR deleted_at IS NOT NULL)
        ');

        DB::statement('DROP INDEX IF EXISTS modulos_materia_nombre_unique');

        Schema::table('modulos', function (Blueprint $table) {
            $table->dropForeign(['materia_id']);
            $table->dropColumn('materia_id');
        });

        echo PHP_EOL . 'Módulos: ahora todos pertenecen a un curso; se eliminó materia_id.' . PHP_EOL;
        if ($eliminadosSinCurso > 0) {
            echo "Aviso: {$eliminadosSinCurso} módulo(s) ya eliminados quedaron sin curso (no afectan al sistema)." . PHP_EOL;
        }
    }

    public function down(): void
    {
        Schema::table('modulos', function (Blueprint $table) {
            $table->foreignId('materia_id')->nullable()->constrained('subjects')->cascadeOnDelete();
        });

        DB::statement('
            UPDATE modulos m
            SET materia_id = c.subject_id
            FROM cursos c
            WHERE c.id = m.curso_id
        ');

        DB::statement('ALTER TABLE modulos DROP CONSTRAINT IF EXISTS modulos_activos_con_curso');
    }
};
