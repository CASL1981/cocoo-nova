<?php

namespace Database\Factories;

use App\Models\Characteristic;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fábrica de características generales (tabla `characteristics`) para las pruebas.
 *
 * Las características reales (`vat_rates`, `supply_article_unit`, `provider_company_type`...) se
 * siembran con sus seeders; aquí solo se crean listas ficticias con nombre y código aleatorios.
 *
 * @extends Factory<Characteristic>
 */
class CharacteristicFactory extends Factory
{
    /**
     * Estado por defecto: característica Activa, sin opciones.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Nombre y código únicos: dos palabras al azar (ej. "alias quia") y un slug de dos
            // palabras sin variar su número (ej. "alias-quia"). Ninguno coincide con los códigos
            // reales en snake_case, así que no choca con los catálogos sembrados.
            'name' => fake()->unique()->words(2, true),
            'code' => fake()->unique()->slug(2, false),
            // Valor crudo del enum Status (Active).
            'status' => 'active',
        ];
    }
}
