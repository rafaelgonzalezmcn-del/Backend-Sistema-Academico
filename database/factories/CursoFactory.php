<?php

namespace Database\Factories;

use App\Models\Curso;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Curso>
 */
class CursoFactory extends Factory
{
    protected $model = Curso::class;

    public function definition(): array
    {
        return [
            'subject_id' => Subject::factory(),
            'section_id' => Section::factory(),
            'teacher_id' => User::factory()->profesor(),
            'estado' => Curso::ESTADO_ABIERTO,
        ];
    }

    /** Curso ya cerrado (solo lectura) */
    public function cerrado(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Curso::ESTADO_CERRADO,
            'closed_at' => now(),
        ]);
    }
}
