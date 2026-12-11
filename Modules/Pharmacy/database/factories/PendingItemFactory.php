<?php

declare(strict_types=1);

namespace Modules\Pharmacy\Database\Factories;

use App\Models\ServicePoint;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Pharmacy\App\Enums\PendingItemStatus;
use Modules\Pharmacy\App\Models\Pending;
use Modules\Pharmacy\App\Models\PendingItem;
use Modules\Shopping\App\Models\Product;

/**
 * Fábrica de ítems de un pendiente (tabla `pharmacy_pending_items`; sin SoftDeletes ni Userstamps).
 *
 * @extends Factory<PendingItem>
 */
class PendingItemFactory extends Factory
{
    protected $model = PendingItem::class;

    /**
     * Estado por defecto: ítem Sin revisión de 1 a 500 unidades, sin enviado ni TB.
     * No busca agotados: SavePendingItem es quien marca Agotado si hay un StockOut activo del genérico.
     */
    public function definition(): array
    {
        return [
            'pending_id' => Pending::factory(),
            'product_id' => Product::factory(),
            // Snapshot desnormalizado del producto: son valores al azar, independientes del Product creado
            // arriba (no coinciden con su descripción ni con su código genérico).
            'product_name' => fake()->words(3, true),
            // Código genérico NO único: así varias pruebas pueden repetir genérico a propósito; las que
            // cruzan con StockOut o InventoryBalance fijan el código.
            'generic_code' => (string) fake()->numberBetween(100000, 99999999),
            'generic_name' => fake()->words(2, true),
            'brand' => fake()->optional()->company(),
            // El destino por defecto es el del encabezado (código de su sede); si el pendiente no se
            // encuentra o no tiene sede, crea una sede nueva y usa su código.
            'destination_code' => fn (array $attributes) => Pending::with('destination')->find($attributes['pending_id'])?->destination?->code
                ?? ServicePoint::factory()->create()->code,
            'quantity' => fake()->numberBetween(1, 500),
            'status' => PendingItemStatus::Unreviewed,
        ];
    }

    /**
     * Ítem Agotado con su número de circular (texto, como en StockOut). No crea el StockOut activo
     * correspondiente: si la prueba lo necesita, lo crea con el mismo `generic_code`.
     */
    public function outOfStock(): static
    {
        return $this->state([
            'status' => PendingItemStatus::OutOfStock,
            'circular_number' => (string) fake()->numberBetween(1000, 999999),
        ]);
    }
}
