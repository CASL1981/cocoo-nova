<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Delivery;
use Modules\Administrative\App\Models\Requisition;

/**
 * Entrega de hoy, sin confirmar (tabla `administrative_deliveries`), sin líneas (DeliveryItem).
 * Las entregas reales las registra RequisitionDeliveries::deliver(), que además mueve el kardex.
 *
 * @extends Factory<Delivery>
 */
final class DeliveryFactory extends Factory
{
    protected $model = Delivery::class;

    /**
     * Estado por defecto: entrega fechada hoy, de una requisición nueva y sin `received_at`
     * (pendiente de recibido: bloquea crear y enviar requisiciones del empleado).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'requisition_id' => Requisition::factory(),
            'delivered_on' => CarbonImmutable::today()->toDateString(),
        ];
    }

    /** Ya confirmada por el empleado (recibido ahora, sin novedad registrada). */
    public function received(): static
    {
        return $this->state(fn () => ['received_at' => now()]);
    }
}
