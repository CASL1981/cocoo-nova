<?php

namespace Modules\Shopping\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shopping\App\Enums\ProductStatus;
use Modules\Shopping\App\Models\Product;

/**
 * Fábrica de productos del catálogo de Compras (tabla `shopping_products`). Los productos reales
 * salen de la hoja `shopping_products` de database/DB.xlsx (ProductSeeder).
 */
class ProductFactory extends Factory
{
    /**
     * Modelo de la fábrica.
     */
    protected $model = Product::class;

    /**
     * Estado por defecto: producto Activo con ítem y código genérico únicos.
     */
    public function definition(): array
    {
        return [
            // Ítem ficticio "PRD-" + 5 dígitos (90.000 valores); el prefijo evita chocar con los ítems
            // numéricos del ERP que homologa ImportInventoryBalances.
            'item' => 'PRD-'.fake()->unique()->numberBetween(10000, 99999),
            'description' => fake()->words(3, true),
            'brand' => fake()->company(),
            'measure_unit' => fake()->randomElement(['Caja', 'Frasco', 'Tableta', 'Unidad']),
            'generic_name' => fake()->word(),
            // Código genérico único de 4 dígitos (9.000 valores): un genérico por producto, aunque en el
            // catálogo real un genérico puede tener varios productos (el buscador de pendientes los agrupa).
            'generic_code' => fake()->unique()->numberBetween(1000, 9999),
            // NIT del proveedor opcional (50 % null), rango de personas jurídicas.
            'supplier_nit' => fake()->optional()->numberBetween(800000000, 999999999),
            'status' => ProductStatus::Active,
        ];
    }
}
