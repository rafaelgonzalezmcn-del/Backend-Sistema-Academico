<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Modulo extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'modulos';

    protected $fillable = [
        'nombre',
        'descripcion',
        'curso_id',
    ];

    /**
     * Curso (materia + sección) al que pertenece el módulo
     */
    public function curso()
    {
        return $this->belongsTo(Curso::class, 'curso_id');
    }

    /**
     * Materia del módulo: se obtiene a través de su curso
     * (desde la etapa 4 el módulo ya no guarda la materia directamente).
     */
    public function materia()
    {
        return $this->hasOneThrough(
            Subject::class,
            Curso::class,
            'id',          // cursos.id
            'id',          // subjects.id
            'curso_id',    // modulos.curso_id
            'subject_id'   // cursos.subject_id
        );
    }

    /**
     * Id de la materia del módulo (se mantiene por compatibilidad con
     * las pantallas que lo leen; viene del curso).
     */
    public function getMateriaIdAttribute(): ?int
    {
        return $this->curso?->subject_id;
    }

    /**
     * Relación con materiales
     */
    public function materiales()
    {
        return $this->hasMany(Material::class);
    }

    /** Tareas del módulo (las borradas con borrado lógico no aparecen). */
    public function tareas()
    {
        return $this->hasMany(Tarea::class);
    }

    /**
     * Obtener número de materiales
     */
    public function getNumMaterialesAttribute()
    {
        return $this->materiales()->count();
    }
}
