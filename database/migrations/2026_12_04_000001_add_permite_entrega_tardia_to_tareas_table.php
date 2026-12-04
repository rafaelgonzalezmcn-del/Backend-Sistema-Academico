<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El profesor decide, por tarea, si acepta entregas después de la fecha límite.
 *
 * - Tareas nuevas: por defecto NO aceptan entregas tardías.
 * - Tareas que ya existían: se marcan como que SÍ las aceptan, porque así
 *   funcionaba el sistema hasta ahora y no se quiere cambiar algo ya publicado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tareas', function (Blueprint $table) {
            $table->boolean('permite_entrega_tardia')->default(false)->after('puntaje_maximo');
        });

        DB::table('tareas')->update(['permite_entrega_tardia' => true]);
    }

    public function down(): void
    {
        Schema::table('tareas', function (Blueprint $table) {
            $table->dropColumn('permite_entrega_tardia');
        });
    }
};
