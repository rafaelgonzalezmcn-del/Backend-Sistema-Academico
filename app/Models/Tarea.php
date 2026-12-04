<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tarea extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'titulo',
        'descripcion',
        'fecha_limite',
        'modulo_id',
        'archivo_ruta',
        'archivo_nombre',
        'archivo_tamano',
        'puntaje_maximo',
        'permite_entrega_tardia',
        'parcial_id',
        'parametro_id',
        'deleted_at'
    ];

    protected $casts = [
        'fecha_limite' => 'datetime',
        'permite_entrega_tardia' => 'boolean',
    ];

    /**
     * Relación con el módulo
     */
    public function modulo()
    {
        return $this->belongsTo(Modulo::class);
    }

    /**
     * Relación con parcial
     */
    public function parcial()
    {
        return $this->belongsTo(Parcial::class);
    }

    /**
     * Relación con parámetro
     */
    public function parametro()
    {
        return $this->belongsTo(Parametro::class);
    }

    /**
     * Relación con entregas
     */
    public function entregas()
    {
        return $this->hasMany(Entrega::class);
    }

    /**
     * Obtener el estado de la tarea
     */
    public function getEstado()
    {
        if (!$this->fecha_limite) {
            return 'pendiente';
        }

        return now()->greaterThan($this->fecha_limite) ? 'vencida' : 'pendiente';
    }

    /**
     * ¿Se puede entregar en este momento?
     * Antes de la fecha límite siempre; después, solo si el profesor lo permitió.
     */
    public function aceptaEntregas(): bool
    {
        if (!$this->fecha_limite || now()->lessThanOrEqualTo($this->fecha_limite)) {
            return true;
        }

        return (bool) $this->permite_entrega_tardia;
    }

    /**
     * Minutos de retraso de una entrega hecha en $fechaEntrega (0 si fue a tiempo).
     */
    public function minutosDeRetraso($fechaEntrega): int
    {
        if (!$this->fecha_limite || !$fechaEntrega) {
            return 0;
        }

        $entrega = \Carbon\Carbon::parse($fechaEntrega);

        // Se redondea hacia arriba: 20 segundos tarde cuenta como 1 minuto de retraso
        return $entrega->greaterThan($this->fecha_limite)
            ? max(1, (int) ceil($this->fecha_limite->diffInSeconds($entrega) / 60))
            : 0;
    }

    /**
     * Verificar si está vencida
     */
    public function isVencida()
    {
        return $this->getEstado() === 'vencida';
    }

    /**
     * Verificar si está pendiente
     */
    public function isPendiente()
    {
        return $this->getEstado() === 'pendiente';
    }
}
