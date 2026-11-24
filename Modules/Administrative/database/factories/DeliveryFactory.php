<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Delivery;
use Modules\Administrative\App\Models\Requisition;

/**
 * Entrega de hoy, sin confirmar.
 *
 * @extends Factory<Delivery>
 */
final class DeliveryFactory extends Factory
{
    protected $model = Delivery::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'requisition_id' => Requisition::factory(),
            'delivered_on' => CarbonImmutable::today()->toDateString(),
        ];
    }

    /** Ya confirmada por el empleado. */
    public function received(): static
    {
        return $this->state(fn () => ['received_at' => now()]);
    }
}
