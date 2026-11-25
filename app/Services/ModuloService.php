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
    public function getByCurso(Curso $curso): array
    {
        $modulos = Modulo::with(['materiales' => function ($query) {
            $query->orderBy('created_at', 'desc');
        }])->where('curso_id', $curso->id)
          ->orderBy('created_at', 'asc')
          ->get();

        return [
            'data' => $modulos,
            'materia' => $curso->subject,
        ];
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
