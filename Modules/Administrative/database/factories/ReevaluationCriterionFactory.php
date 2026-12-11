<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\ReevaluationCriterion;

/**
 * Fábrica de criterios de reevaluación FO-400-38 (tabla `administrative_reevaluation_criteria`).
 *
 * @extends Factory<ReevaluationCriterion>
 */
final class ReevaluationCriterionFactory extends Factory
{
    protected $model = ReevaluationCriterion::class;

    /**
     * Estado por defecto: criterio Activo con peso 25 y escala 1/4/5 (Incumple/Cumple/Mejora).
     *
     * Peso 25: cuatro criterios activos suman 100, lo que exige la app para los activos.
     * Calificación = Σ(escala × peso) / Σ(peso × escala máxima) × 100. Ejemplo con cuatro criterios:
     * tres en 5 y uno en 1 → (5×25×3 + 1×25) / (25×5×4) × 100 = 400 / 500 × 100 = 80 → Aprobado (> 70).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Orden al azar (1–50); puede repetirse: las pruebas que dependen del orden lo fijan.
            'sort_order' => fake()->numberBetween(1, 50),
            'name' => 'Criterio de prueba '.fake()->unique()->numerify('######'),
            'description' => null,
            'weight' => 25,
            'low_label' => 'Incumple',
            'low_value' => 1,
            'mid_label' => 'Cumple',
            'mid_value' => 4,
            'high_label' => 'Mejora',
            'high_value' => 5,
            'status' => 'active',
        ];
    }
}
