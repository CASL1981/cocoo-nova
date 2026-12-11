<?php

declare(strict_types=1);

namespace Modules\Pharmacy\Database\Factories;

use App\Models\ServicePoint;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Pharmacy\App\Enums\NewProductStatus;
use Modules\Pharmacy\App\Models\NewProduct;
use Modules\Shopping\App\Models\Product;

/**
 * Fábrica de solicitudes de productos nuevos sin codificación (tabla `pharmacy_new_products`).
 *
 * @extends Factory<NewProduct>
 */
class NewProductFactory extends Factory
{
    protected $model = NewProduct::class;

    /**
     * Estado por defecto: solicitud Sin asignar, sin ítem asociado, de un usuario nuevo y para una
     * sede nueva (farmacia, no Oficina Principal). `normalized_name` lo calcula el modelo al guardar;
     * el bloqueo de duplicados lo aplica SaveNewProduct, no la fábrica.
     */
    public function definition(): array
    {
        return [
            // Rango amplio para no repetir nombres (el bloqueo de duplicados compara el nombre).
            'product_name' => 'PRODUCTO '.fake()->unique()->numberBetween(100000, 99999999),
            'brand' => fake()->optional()->company(),
            'quantity' => fake()->numberBetween(1, 500),
            // Código de la sede destino (sin llave foránea): se crea la sede y se guarda su código.
            'destination_code' => fn () => ServicePoint::factory()->create()->code,
            // El usuario solicitante tiene su propia sede, distinta del destino; las pruebas de alcance
            // por sede deben alinear ambas.
            'user_id' => User::factory(),
            'status' => NewProductStatus::Unassigned,
        ];
    }

    /**
     * Asociada a un ítem del catálogo (lista para asignar unidades). Usa el producto recibido o crea uno.
     * Sigue Sin asignar: asociar no cambia el estado.
     */
    public function linked(?Product $product = null): static
    {
        return $this->state(fn () => ['product_id' => $product !== null ? $product->id : Product::factory()]);
    }

    /**
     * Cumplida: asociada a un ítem, con todo lo pedido enviado hoy (enviado = cantidad,
     * ej. 120 pedidas → 120 enviadas). Sin TB; lista para "Asignar TB".
     */
    public function fulfilled(): static
    {
        return $this->linked()->state(fn (array $attributes) => [
            'send_quantity' => $attributes['quantity'],
            'date_send' => now()->toDateString(),
            'status' => NewProductStatus::Fulfilled,
        ]);
    }
}
