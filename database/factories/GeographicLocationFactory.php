<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\GeographicLevel;
use App\Models\GeographicLocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fábrica de la tabla jerárquica `geographic_locations` (país → departamento → ciudad).
 *
 * Por defecto crea un país; department() y city() crean su padre si no se indica, respetando
 * la jerarquía que exige SaveGeographicLocation (departamento → país, ciudad → departamento).
 *
 * @extends Factory<GeographicLocation>
 */
final class GeographicLocationFactory extends Factory
{
    protected $model = GeographicLocation::class;

    /**
     * Estado por defecto: país Activo, sin padre y sin población.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'level' => GeographicLevel::Country,
            'parent_id' => null,
            // Código único global: "T" + 6 dígitos (ej. "T048213"). La "T" de prueba evita chocar
            // con los códigos reales (ISO alfa-2 como "CO", DANE como "05001").
            'code' => 'T'.fake()->unique()->numerify('######'),
            'name' => fake()->unique()->country(),
            'population' => null,
            'status' => 'active',
        ];
    }

    /**
     * Departamento. Recibe el país padre; si es null crea un país nuevo.
     * El nombre lleva 4 dígitos para ser único (ej. "Departamento 0412").
     */
    public function department(?GeographicLocation $country = null): self
    {
        return $this->state(fn () => [
            'level' => GeographicLevel::Department,
            'parent_id' => $country->id ?? GeographicLocation::factory(),
            'name' => 'Departamento '.fake()->unique()->numerify('####'),
        ]);
    }

    /**
     * Ciudad. Recibe el departamento padre; si es null crea un departamento (y su país).
     */
    public function city(?GeographicLocation $department = null): self
    {
        return $this->state(fn () => [
            'level' => GeographicLevel::City,
            'parent_id' => $department->id ?? GeographicLocation::factory()->department(),
            'name' => fake()->unique()->city(),
        ]);
    }
}
