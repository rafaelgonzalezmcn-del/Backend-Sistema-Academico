<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Un curso es una materia dictada en una sección concreta.
 *
 * Ejemplo: "Matemática en 1.º A 2026". La misma materia en otra sección,
 * o en otro año lectivo, es OTRO curso con sus propios módulos, tareas
 * y notas.
 *
 * El año lectivo no se guarda aquí: se obtiene desde la sección.
 */
class Curso extends Model
{
    use HasFactory;

    protected $table = 'cursos';

    const ESTADO_ABIERTO = 'abierto';
    const ESTADO_CERRADO = 'cerrado';

    protected $fillable = [
        'subject_id',
        'section_id',
        'teacher_id',
        'estado',
        'closed_at',
        'closed_by_user_id',
    ];

    protected $casts = [
        'closed_at' => 'datetime',
    ];

    // ── Relaciones ──────────────────────────────────────────────

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function section()
    {
        return $this->belongsTo(Section::class);
    }

    /** Profesor titular del curso */
    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function closedBy()
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    public function horarios()
    {
        return $this->hasMany(ClassSchedule::class, 'curso_id');
    }

    public function modulos()
    {
        return $this->hasMany(Modulo::class, 'curso_id');
    }

    /** Registros del historial académico (actas) de este curso */
    public function historial()
    {
        return $this->hasMany(StudentCourse::class, 'curso_id');
    }

    // ── Consultas frecuentes ────────────────────────────────────

    public function scopeAbiertos($query)
    {
        return $query->where('estado', self::ESTADO_ABIERTO);
    }

    public function scopeDelAnio($query, int $schoolYearId)
    {
        return $query->whereHas('section', fn ($q) => $q->where('school_year_id', $schoolYearId));
    }

    public function estaCerrado(): bool
    {
        return $this->estado === self::ESTADO_CERRADO;
    }

    /**
     * Busca el curso de una materia en una sección; si no existe lo crea.
     * El profesor solo se asigna cuando el curso todavía no tiene titular.
     */
    public static function obtenerOCrear(int $subjectId, int $sectionId, ?int $teacherId = null): self
    {
        $curso = static::firstOrCreate(
            ['subject_id' => $subjectId, 'section_id' => $sectionId],
            ['teacher_id' => $teacherId, 'estado' => self::ESTADO_ABIERTO]
        );

        if (!$curso->teacher_id && $teacherId) {
            $curso->update(['teacher_id' => $teacherId]);
        }

        return $curso;
    }
}
