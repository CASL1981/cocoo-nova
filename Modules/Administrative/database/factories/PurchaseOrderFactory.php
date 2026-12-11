<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use App\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\PurchaseOrder;

/**
 * Orden de compra libre en borrador, sin líneas ni número (tabla `administrative_purchase_orders`).
 * El número lo asigna AssignPurchaseOrderNumber al crear o aprobar según los parámetros del proceso.
 *
 * @extends Factory<PurchaseOrder>
 */
final class PurchaseOrderFactory extends Factory
{
    protected $model = PurchaseOrder::class;

    /**
     * Estado por defecto: Borrador con fecha de hoy, sin período, categoría ni requisiciones.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider_id' => Provider::factory(),
            // Snapshot del proveedor: nombre y NIT propios de la orden, independientes del Provider
            // creado arriba (no coinciden con él; si la prueba compara, debe fijarlos).
            'provider_name' => 'PROVEEDOR DE PRUEBA '.fake()->unique()->numerify('#####'),
            // NIT ficticio de 9 dígitos que empieza por 9.
            'provider_nit' => fake()->unique()->numerify('9########'),
            'order_date' => CarbonImmutable::today()->toDateString(),
            // Sitio y tiempo de entrega fijos; en la app salen de CompanySettings::purchase_delivery_*.
            'delivery_place' => 'Oficina Principal',
            'delivery_time' => '5 días hábiles',
            'status' => 'draft',
        ];
    }
}
