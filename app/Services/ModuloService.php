<?php

namespace App\Services;

use App\Support\ArchivoPrivado;
use App\Models\Curso;
use App\Models\Modulo;
use App\Support\AccesoCurso;
use App\Models\Subject;
use App\Models\User;
use App\Traits\LogsActivity;

class ModuloService
{
    use LogsActivity;
    /**
     * Módulos de un curso (materia + sección) con sus materiales
     */
    /**
     * Módulos del curso con sus materiales y sus tareas, en pocas consultas.
     *
     * Hallazgo AR-1: antes el aula pedía las tareas de cada módulo y las
     * entregas de cada tarea por separado (unas 50 peticiones en un curso
     * normal). Ahora todo llega aquí:
     * - al estudiante, cada tarea con SU entrega (una sola consulta para todas);
     * - al profesor y al admin, cada tarea con el resumen de entregas
     *   (entregados / total de estudiantes de la sección).
     */
    public function getByCurso(Curso $curso, ?User $usuario = null): array
    {
        $modulos = Modulo::with([
            'materiales' => fn ($query) => $query->orderBy('created_at', 'desc'),
            'tareas' => fn ($query) => $query->orderBy('fecha_limite', 'asc')->withCount('entregas'),
        ])->where('curso_id', $curso->id)
          ->orderBy('created_at', 'asc')
          ->get();

        if ($usuario) {
            $this->completarTareas($curso, $modulos->flatMap->tareas, $usuario);
        }

        return [
            'data' => $modulos,
            'materia' => $curso->subject,
        ];
    }

    /** Agrega a cada tarea lo que necesita ver ese usuario en el aula. */
    private function completarTareas(Curso $curso, $tareas, User $usuario): void
    {
        if ($tareas->isEmpty()) {
            return;
        }

        if (AccesoCurso::esEstudiante($usuario)) {
            $entregas = \App\Models\Entrega::whereIn('tarea_id', $tareas->pluck('id'))
                ->where('estudiante_id', $usuario->id)
                ->get()
                ->keyBy('tarea_id');

            foreach ($tareas as $tarea) {
                $tarea->setRelation('entregaDelEstudiante', $entregas->get($tarea->id));
            }
            return;
        }

        $totalEstudiantes = AccesoCurso::estudiantes($curso)->count();
        foreach ($tareas as $tarea) {
            // Mismo cálculo que GET /entregas/{tarea} (meta.resumen)
            $tarea->resumen_entregas = [
                'total_estudiantes' => $totalEstudiantes,
                'total_entregados' => $tarea->entregas_count,
                'total_faltan' => $totalEstudiantes - $tarea->entregas_count,
            ];
        }
    }

    /**
     * ¿Ya existe en el curso un módulo con ese nombre?
     */
    public function nombreRepetido(Curso $curso, string $nombre, ?int $exceptoModuloId = null): bool
    {
        return Modulo::where('curso_id', $curso->id)
            ->where('nombre', $nombre)
            ->when($exceptoModuloId, fn ($q) => $q->where('id', '!=', $exceptoModuloId))
            ->exists();
    }

    /**
     * Crear módulo dentro de un curso
     */
    public function create(array $data, Curso $curso): Modulo
    {
        $modulo = Modulo::create([
            'nombre' => $data['nombre'],
            'descripcion' => $data['descripcion'] ?? null,
            'curso_id' => $curso->id,
        ]);

        $this->logActivity($this->logEvent('modulo', 'created'), $modulo, null, true);

        return $modulo->load('materiales');
    }

    /**
     * Actualizar módulo
     */
    public function update(Modulo $modulo, array $data): Modulo
    {
        $oldData = [
            'nombre' => $modulo->nombre,
            'descripcion' => $modulo->descripcion
        ];
        
        $modulo->update([
            'nombre' => $data['nombre'] ?? $modulo->nombre,
            'descripcion' => $data['descripcion'] ?? $modulo->descripcion
        ]);

        $changes = $this->getChanges($oldData, $data);
        $this->logActivity($this->logEvent('modulo', 'updated'), $modulo, $changes);

        return $modulo;
    }

    /**
     * Eliminar módulo (y sus materiales)
     */
    public function delete(Modulo $modulo): void
    {
        // Eliminar archivos físicos de materiales
        foreach ($modulo->materiales as $material) {
            ArchivoPrivado::eliminar($material->ruta);
        }

        $modulo->delete();

        $this->logActivity($this->logEvent('modulo', 'deleted'), $modulo, null, true);
    }

    /**
     * Obtener un módulo específico
     */
    public function getById(int $moduloId): Modulo
    {
        return Modulo::with('materiales')->findOrFail($moduloId);
    }

    /**
     * ¿El usuario tiene algún curso de esta materia al que pueda entrar?
     */
    public function canAccessMateria(User $user, int $materiaId): bool
    {
        if (AccesoCurso::esAdmin($user)) {
            return true;
        }

        if (AccesoCurso::esProfesor($user)) {
            return Curso::where('subject_id', $materiaId)->where('teacher_id', $user->id)->exists();
        }

        return AccesoCurso::resolver($user, $materiaId) !== null;
    }
}
