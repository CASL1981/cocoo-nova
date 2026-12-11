<?php

namespace Database\Factories;

use App\Enums\ServicePointStatus;
use App\Enums\ServicePointType;
use App\Models\ServicePoint;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fábrica de sedes / puntos de servicio (tabla `service_points`).
 *
 * @extends Factory<ServicePoint>
 */
class ServicePointFactory extends Factory
{
    protected $model = ServicePoint::class;

    /**
     * Estado por defecto: farmacia Activa sin mínimo ni máximo. Nunca es la Oficina Principal
     * (código '1', ServicePoint::HEADQUARTERS_CODE), así un usuario de esta sede no tiene el
     * alcance de todas las sedes; las pruebas que lo necesitan crean la sede con código '1'.
     */
    public function definition(): array
    {
        return [
            // Código único al azar entre 9000 y 99999 (91.000 valores): nunca se agota, a diferencia
            // de elegir entre una lista fija de códigos reales con unique(), y no choca con el '1'.
            'code' => (string) fake()->unique()->numberBetween(9000, 99999),
            'name' => fake()->company().' Punto de Servicio',
            // Abreviatura obligatoria y única (encabeza las columnas del consolidado de pendientes),
            // ej. "SEDE 48213".
            'abbreviation' => 'SEDE '.fake()->unique()->numberBetween(1000, 999999),
            'type' => ServicePointType::Pharmacy,
            'address' => fake()->address(),
            // Celular ficticio de 10 dígitos que empieza por 3.
            'phone' => fake()->numerify('3#########'),
            'minimum' => null,
            'maximum' => null,
            'status' => ServicePointStatus::Active,
        ];
    }
}
