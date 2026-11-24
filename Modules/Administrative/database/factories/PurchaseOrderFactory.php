<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use App\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\PurchaseOrder;

/**
 * Orden de compra libre en borrador, sin líneas ni número.
 *
 * @extends Factory<PurchaseOrder>
 */
final class PurchaseOrderFactory extends Factory
{
    protected $model = PurchaseOrder::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider_id' => Provider::factory(),
            'provider_name' => 'PROVEEDOR DE PRUEBA '.fake()->unique()->numerify('#####'),
            'provider_nit' => fake()->unique()->numerify('9########'),
            'order_date' => CarbonImmutable::today()->toDateString(),
            'delivery_place' => 'Oficina Principal',
            'delivery_time' => '5 días hábiles',
            'status' => 'draft',
        ];
    }
}
