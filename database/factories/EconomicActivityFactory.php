<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\EconomicActivity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fábrica de actividades económicas CIIU (tabla `economic_activities`) para las pruebas.
 *
 * El catálogo real sale de `database/data/ciiu.csv` (ReferenceCatalogSeeder); aquí los datos son ficticios.
 *
 * @extends Factory<EconomicActivity>
 */
final class EconomicActivityFactory extends Factory
{
    protected $model = EconomicActivity::class;

    /**
     * Estado por defecto: actividad Activa con código de 4 dígitos.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Código CIIU de 4 dígitos entre 1000 y 9999 (9.000 valores únicos, ej. "4645").
            // Puede coincidir con un código real, pero las pruebas no siembran el CSV.
            // La descripción lleva un número de 5 dígitos para ser única (ej. "Actividad de prueba 03817").
            'code' => (string) fake()->unique()->numberBetween(1000, 9999),
            'description' => 'Actividad de prueba '.fake()->unique()->numerify('#####'),
            'status' => 'active',
        ];
    }
}
