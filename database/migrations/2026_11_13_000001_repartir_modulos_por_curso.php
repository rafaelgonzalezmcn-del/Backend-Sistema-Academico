<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Etapa 2 del rediseño "curso = materia + sección".
 *
 * 1. El nombre de un módulo pasa a ser único DENTRO DE SU CURSO (antes lo
 *    era dentro de la materia). Así dos secciones pueden tener cada una su
 *    "Unidad 1".
 *
 * 2. Reparte los módulos que quedaron pendientes en la etapa 1: los de
 *    materias que se dictan en varios cursos y que hasta ahora todos
 *    compartían.
 *
 *    Para cada módulo compartido:
 *      - Se decide a qué curso pertenece cada entrega, según la sección
 *        actual del estudiante (o, si ya fue promovido, según su historial).
 *      - Reciben el módulo los cursos abiertos y los que tengan entregas.
 *      - El primero de esos cursos se queda con el módulo original.
 *      - Para cada uno de los demás se crea una COPIA del módulo con sus
 *        materiales, parciales, parámetros y tareas, y las entregas de sus
 *        estudiantes se mueven a la copia. Los archivos se duplican para que
 *        borrar en un curso no afecte al otro.
 *
 *    No se pierde ninguna entrega ni ninguna nota.
 *
 * Los módulos de materias sin ningún curso (sin horarios) se dejan como
 * están: solo el administrador puede verlos.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── 1. Unicidad del nombre por curso ──────────────────────────
        DB::statement('DROP INDEX IF EXISTS modulos_materia_nombre_unique');
        DB::statement('
            CREATE UNIQUE INDEX IF NOT EXISTS modulos_curso_nombre_unique
            ON modulos (curso_id, nombre)
            WHERE deleted_at IS NULL AND curso_id IS NOT NULL
        ');

        // ── 2. Repartir módulos compartidos ───────────────────────────
        if (!\Illuminate\Support\Facades\Schema::hasColumn('modulos', 'materia_id')) {
            return; // etapa 4 ya aplicada: no quedan módulos por repartir
        }

        $pendientes = DB::table('modulos')
            ->whereNull('curso_id')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get();

        $repartidos = 0;
        $copias = 0;
        $entregasMovidas = 0;
        $sinCurso = 0;

        foreach ($pendientes as $modulo) {
            $cursos = DB::table('cursos')
                ->where('subject_id', $modulo->materia_id)
                ->orderBy('id')
                ->get();

            if ($cursos->isEmpty()) {
                $sinCurso++;
                continue;
            }

            $tareaIds = DB::table('tareas')->where('modulo_id', $modulo->id)->pluck('id');
            $entregas = DB::table('entregas')->whereIn('tarea_id', $tareaIds)->get();

            // ¿A qué curso pertenece cada entrega?
            $cursoDeEntrega = [];
            foreach ($entregas as $entrega) {
                $cursoDeEntrega[$entrega->id] = $this->cursoDelEstudiante(
                    (int) $entrega->estudiante_id,
                    (int) $modulo->materia_id,
                    $cursos
                );
            }

            // Cursos que reciben el módulo: los abiertos y los que tienen entregas
            $conEntregas = array_filter(array_unique(array_values($cursoDeEntrega)));
            $destinos = $cursos
                ->filter(fn ($c) => $c->estado === 'abierto' || in_array($c->id, $conEntregas, true))
                ->values();

            if ($destinos->isEmpty()) {
                $destinos = $cursos->take(1)->values();
            }

            // El primero conserva el módulo original
            $principal = $destinos->first();
            DB::table('modulos')->where('id', $modulo->id)->update(['curso_id' => $principal->id]);
            $repartidos++;

            // Los demás reciben una copia
            foreach ($destinos->slice(1) as $curso) {
                $mapaTareas = $this->copiarModulo($modulo, (int) $curso->id);
                $copias++;

                foreach ($entregas as $entrega) {
                    if ($cursoDeEntrega[$entrega->id] === $curso->id && isset($mapaTareas[$entrega->tarea_id])) {
                        DB::table('entregas')
                            ->where('id', $entrega->id)
                            ->update(['tarea_id' => $mapaTareas[$entrega->tarea_id]]);
                        $entregasMovidas++;
                    }
                }
            }
        }

        echo PHP_EOL;
        echo "Módulos compartidos repartidos:       {$repartidos}" . PHP_EOL;
        echo "Copias de módulos creadas:            {$copias}" . PHP_EOL;
        echo "Entregas movidas a su curso:          {$entregasMovidas}" . PHP_EOL;
        echo "Módulos de materias sin ningún curso: {$sinCurso}" . PHP_EOL;
    }

    public function down(): void
    {
        // El reparto no se puede deshacer automáticamente (para eso está el
        // respaldo). Solo se retira el índice nuevo; el índice antiguo por
        // materia no se restaura porque las copias lo incumplirían.
        DB::statement('DROP INDEX IF EXISTS modulos_curso_nombre_unique');
    }

    /**
     * Curso que le corresponde a un estudiante en una materia:
     * el de su sección actual o, si no hay, el último de su historial.
     */
    private function cursoDelEstudiante(int $estudianteId, int $materiaId, $cursos): ?int
    {
        $sectionId = DB::table('users')->where('id', $estudianteId)->value('section_id');

        if ($sectionId) {
            $actual = $cursos->firstWhere('section_id', $sectionId);
            if ($actual) {
                return (int) $actual->id;
            }
        }

        $delHistorial = DB::table('student_courses')
            ->where('student_id', $estudianteId)
            ->where('subject_id', $materiaId)
            ->whereNotNull('curso_id')
            ->orderByDesc('id')
            ->value('curso_id');

        return $delHistorial ? (int) $delHistorial : null;
    }

    /**
     * Copia un módulo completo a otro curso.
     * Devuelve [id de tarea original => id de la tarea copiada].
     */
    private function copiarModulo(object $modulo, int $cursoId): array
    {
        $nuevoModuloId = $this->clonar('modulos', $modulo, ['curso_id' => $cursoId]);

        foreach (DB::table('materiales')->where('modulo_id', $modulo->id)->get() as $material) {
            $this->clonar('materiales', $material, [
                'modulo_id' => $nuevoModuloId,
                'ruta' => $this->copiarArchivo($material->ruta),
            ]);
        }

        $mapaParciales = [];
        $mapaParametros = [];

        foreach (DB::table('parciales')->where('modulo_id', $modulo->id)->get() as $parcial) {
            $mapaParciales[$parcial->id] = $this->clonar('parciales', $parcial, ['modulo_id' => $nuevoModuloId]);

            foreach (DB::table('parametros')->where('parcial_id', $parcial->id)->get() as $parametro) {
                $mapaParametros[$parametro->id] = $this->clonar('parametros', $parametro, [
                    'parcial_id' => $mapaParciales[$parcial->id],
                ]);
            }
        }

        $mapaTareas = [];

        foreach (DB::table('tareas')->where('modulo_id', $modulo->id)->get() as $tarea) {
            $mapaTareas[$tarea->id] = $this->clonar('tareas', $tarea, [
                'modulo_id' => $nuevoModuloId,
                'parcial_id' => $tarea->parcial_id ? ($mapaParciales[$tarea->parcial_id] ?? null) : null,
                'parametro_id' => $tarea->parametro_id ? ($mapaParametros[$tarea->parametro_id] ?? null) : null,
                'archivo_ruta' => $this->copiarArchivo($tarea->archivo_ruta),
            ]);
        }

        return $mapaTareas;
    }

    /** Inserta una copia de la fila cambiando solo los campos indicados. */
    private function clonar(string $tabla, object $fila, array $cambios): int
    {
        $datos = (array) $fila;
        unset($datos['id']);

        return (int) DB::table($tabla)->insertGetId(array_merge($datos, $cambios));
    }

    /**
     * Duplica un archivo subido y devuelve la ruta de la copia.
     * Si el archivo no existe en disco se conserva la ruta original.
     */
    private function copiarArchivo(?string $ruta): ?string
    {
        if (!$ruta) {
            return $ruta;
        }

        foreach (['local', 'public'] as $disco) {
            if (Storage::disk($disco)->exists($ruta)) {
                $carpeta = trim(dirname($ruta), '.\\/');
                $copia = ($carpeta !== '' ? $carpeta . '/' : '') . Str::random(10) . '_' . basename($ruta);

                Storage::disk($disco)->copy($ruta, $copia);

                return $copia;
            }
        }

        return $ruta;
    }
};
