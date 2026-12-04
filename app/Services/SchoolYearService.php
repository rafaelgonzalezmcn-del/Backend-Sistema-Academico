<?php

namespace App\Services;

use App\Models\SchoolYear;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Traits\LogsActivity;

class SchoolYearService
{
    use LogsActivity;

    const CACHE_KEY_ACTIVE = 'school_year_active';
    const CACHE_TTL = 3600; // 1 hora

    /**
     * Listar años lectivos
     */
    public function index(array $filters): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $perPage = \App\Support\Paginacion::porPagina($filters['per_page'] ?? null);
        $query = SchoolYear::withCount(['sections']);

        if (!empty($filters['only_active'])) {
            $query->where('active', true);
        }

        return $query->ordered()->paginate($perPage);
    }

    /**
     * Contar años lectivos
     */
    public function count(array $filters): int
    {
        $query = SchoolYear::query();

        if (!empty($filters['only_active'])) {
            $query->where('active', true);
        }

        return $query->count();
    }

    /**
     * Crear año lectivo
     * USA TRANSACTION:确保 atomicidad - si falla la creación, no quedan años deshabilitados
     */
    public function create(array $data): SchoolYear
    {
        return DB::transaction(function () use ($data) {
            // Un año nuevo solo nace activo si no hay otro activo (por ejemplo,
            // el primer año del sistema). Antes, crear 2027-2028 "activo"
            // desactivaba sin aviso el año en curso y profesores y estudiantes
            // perdían todas sus materias. Para cambiar de año se usa "Activar".
            if (!empty($data['active']) && SchoolYear::where('active', true)->exists()) {
                $data['active'] = false;
            }
            if (!empty($data['active'])) {
                Cache::forget(self::CACHE_KEY_ACTIVE);
            }

            $schoolYear = SchoolYear::create($data);

            $this->logActivity($this->logEvent('school_year', 'created'), $schoolYear, null, true);

            return $schoolYear;
        });
    }

    /**
     * Ver año lectivo
     */
    public function show(SchoolYear $schoolYear): SchoolYear
    {
        // grades eliminado - los grados ya no tienen año lectivo
        return $schoolYear->load(['sections']);
    }

    /**
     * Actualizar año lectivo
     * USA TRANSACTION:确保 atomicidad - si falla update, no quedan años deshabilitados
     */
    public function update(SchoolYear $schoolYear, array $data): SchoolYear
    {
        return DB::transaction(function () use ($schoolYear, $data) {
            // Editar un año no cambia cuál está activo: eso se hace solo con
            // "Activar" (que avisa si quedan cursos sin cerrar). Antes, marcar
            // la casilla "Activo" al editar desactivaba el año en curso sin aviso.
            unset($data['active']);

            $schoolYear->update($data);

            $this->logActivity($this->logEvent('school_year', 'updated'), $schoolYear, null, true);

            return $schoolYear;
        });
    }

    /**
     * Cursos abiertos (sin cerrar) del año que está activo ahora.
     * Se muestran como aviso antes de activar otro año.
     */
    public function cursosAbiertosDelAnioActivo(): array
    {
        $activo = SchoolYear::where('active', true)->first();
        if (!$activo) {
            return ['anio' => null, 'cursos_abiertos' => 0];
        }

        $abiertos = \App\Models\Curso::abiertos()
            ->whereHas('section', fn ($q) => $q->where('school_year_id', $activo->id))
            ->count();

        return ['anio' => $activo->name, 'anio_id' => $activo->id, 'cursos_abiertos' => $abiertos];
    }

    /**
     * Activar año lectivo
     */
    public function activate(SchoolYear $schoolYear): SchoolYear
    {
        return DB::transaction(function () use ($schoolYear) {
            // Desactivar todos los demás años lectivos
            SchoolYear::where('id', '!=', $schoolYear->id)->update(['active' => false]);

            // Activar el seleccionado
            $schoolYear->update(['active' => true]);

            // Limpiar cache
            Cache::forget(self::CACHE_KEY_ACTIVE);

            $this->logActivity($this->logEvent('school_year', 'activated'), $schoolYear, null, true);

            return $schoolYear;
        });
    }

    /**
     * Obtener el año lectivo activo actual (CON CACHE)
     */
    public function getActive(): ?SchoolYear
    {
        return Cache::remember(self::CACHE_KEY_ACTIVE, self::CACHE_TTL, function () {
            return SchoolYear::where('active', true)->first();
        });
    }

    /**
     * Forzar recarga del año activo (sin cache)
     */
    public function getActiveFresh(): ?SchoolYear
    {
        return SchoolYear::where('active', true)->first();
    }
}
