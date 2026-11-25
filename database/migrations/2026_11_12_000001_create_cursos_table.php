<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 1 del rediseño "curso = materia + sección".
 *
 * Un CURSO es una materia dictada en una sección concreta (y la sección ya
 * pertenece a un año lectivo). Ejemplo: "Matemática en 1.º A 2026".
 *
 * Antes, los módulos, tareas y notas colgaban solo de la materia, así que
 * todas las secciones y todos los años compartían el mismo contenido.
 *
 * Esta migración solo AGREGA estructura (no borra ni cambia nada existente):
 *   - tabla cursos
 *   - columna curso_id (opcional por ahora) en class_schedules, modulos
 *     y student_courses
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cursos', function (Blueprint $table) {
            $table->id();

            // restrictOnDelete: no se puede borrar una materia o sección que
            // tenga cursos, para no perder tareas y notas por accidente.
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();

            // Profesor titular: un solo profesor por curso
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();

            // abierto = se puede trabajar; cerrado = solo lectura
            $table->string('estado', 20)->default('abierto');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // Una materia solo puede existir una vez en cada sección
            $table->unique(['subject_id', 'section_id'], 'cursos_materia_seccion_unique');
            $table->index('section_id', 'idx_cursos_seccion');
            $table->index('teacher_id', 'idx_cursos_profesor');
        });

        // La base de datos rechaza cualquier estado que no sea uno de estos dos
        DB::statement("ALTER TABLE cursos ADD CONSTRAINT cursos_estado_check CHECK (estado IN ('abierto', 'cerrado'))");

        Schema::table('class_schedules', function (Blueprint $table) {
            $table->foreignId('curso_id')->nullable()->constrained('cursos')->nullOnDelete();
            $table->index('curso_id', 'idx_class_schedules_curso');
        });

        Schema::table('modulos', function (Blueprint $table) {
            $table->foreignId('curso_id')->nullable()->constrained('cursos')->restrictOnDelete();
            $table->index('curso_id', 'idx_modulos_curso');
        });

        Schema::table('student_courses', function (Blueprint $table) {
            $table->foreignId('curso_id')->nullable()->constrained('cursos')->nullOnDelete();
            $table->index('curso_id', 'idx_student_courses_curso');
        });
    }

    public function down(): void
    {
        Schema::table('student_courses', function (Blueprint $table) {
            $table->dropForeign(['curso_id']);
            $table->dropIndex('idx_student_courses_curso');
            $table->dropColumn('curso_id');
        });

        Schema::table('modulos', function (Blueprint $table) {
            $table->dropForeign(['curso_id']);
            $table->dropIndex('idx_modulos_curso');
            $table->dropColumn('curso_id');
        });

        Schema::table('class_schedules', function (Blueprint $table) {
            $table->dropForeign(['curso_id']);
            $table->dropIndex('idx_class_schedules_curso');
            $table->dropColumn('curso_id');
        });

        Schema::dropIfExists('cursos');
    }
};
