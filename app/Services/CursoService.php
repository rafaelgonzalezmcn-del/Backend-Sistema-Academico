<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\User;
use App\Support\AccesoCurso;

/**
 * Consultas de un curso (materia + sección) que usa el aula.
 */
class CursoService
{
    /**
     * Participantes del curso: su profesor y los estudiantes activos de la
     * sección. Mismo formato que GET /subjects/{subject}/participantes.
     */
    public function participantes(Curso $curso): array
    {
        $curso->loadMissing('teacher');

        $fila = fn (User $u, string $rol) => [
            'id' => $u->id,
            'nombre' => trim($u->first_name . ' ' . $u->last_name),
            'email' => $u->email,
            'rol' => $rol,
            'has_selfie' => !empty($u->selfie),
        ];

        $lista = [];
        if ($curso->teacher) {
            $lista[] = $fila($curso->teacher, 'profesor');
        }

        $estudiantes = AccesoCurso::estudiantes($curso)
            ->where('activo', true)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        foreach ($estudiantes as $estudiante) {
            $lista[] = $fila($estudiante, 'estudiante');
        }

        return $lista;
    }
}
