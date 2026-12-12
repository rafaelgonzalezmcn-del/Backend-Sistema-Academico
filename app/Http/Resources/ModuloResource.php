<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ModuloResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            // El módulo pertenece a un curso (AR-2). materia_id se sigue enviando
            // por compatibilidad: se obtiene desde el curso.
            'curso_id' => $this->curso_id,
            'materia_id' => $this->materia_id,
            // Si los materiales ya vienen cargados se cuentan sin otra consulta
            'num_materiales' => $this->num_materiales
                ?? ($this->relationLoaded('materiales') ? $this->materiales->count() : $this->materiales()->count()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            
            // Relación con materia
            'materia' => $this->whenLoaded('materia', function () {
                return [
                    'id' => $this->materia->id,
                    'name' => $this->materia->name,
                ];
            }),
            
            // Tareas del módulo (lista de módulos del aula, hallazgo AR-1)
            'tareas' => $this->whenLoaded('tareas', fn () => TareaResource::collection($this->tareas)->resolve($request)),

            // Relación con materiales
            'materiales' => $this->whenLoaded('materiales', function () {
                return MaterialResource::collection($this->materiales);
            }),
        ];
    }
}
