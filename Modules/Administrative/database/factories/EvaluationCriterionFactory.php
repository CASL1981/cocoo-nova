<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * Fábrica de criterios de evaluación de proveedores FO-400-37 (tabla `administrative_evaluation_criteria`).
 *
 * @extends Factory<EvaluationCriterion>
 */
final class EvaluationCriterionFactory extends Factory
{
    protected $model = EvaluationCriterion::class;

    /**
     * Estado por defecto: criterio Activo con tipo de suministro e impacto al azar.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Valores crudos de SupplyType: Bien (good) o Servicio (service).
            'supply_type' => fake()->randomElement(['good', 'service']),
            // Descripción única (la app la exige única sin distinguir mayúsculas), ej. "Servicio de prueba 482913".
            'description' => 'Servicio de prueba '.fake()->unique()->numerify('######'),
            // Valores crudos de ProviderImpact (Alto/Medio/Bajo, puntaje 2/1/0). Es al azar: solo los de
            // impacto Alto entran a la reevaluación FO-400-38, así que esas pruebas deben fijar 'high'.
            'impact' => fake()->randomElement(['high', 'medium', 'low']),
            // Texto de una opción de la característica `provider_follow_up_method`.
            'follow_up' => 'Evaluación inicial y reevaluación',
            'status' => 'active',
        ];
    }
}
