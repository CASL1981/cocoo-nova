<?php

declare(strict_types=1);

namespace Modules\Pharmacy\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Pharmacy\App\Models\InventoryBalance;

/**
 * Fábrica de saldos de inventario del ERP (tabla `pharmacy_inventory_balances`). En la app la tabla
 * se reemplaza completa en cada carga con ImportInventoryBalances.
 *
 * @extends Factory<InventoryBalance>
 */
class InventoryBalanceFactory extends Factory
{
    /**
     * Modelo de la fábrica.
     */
    protected $model = InventoryBalance::class;

    /**
     * Estado por defecto: ítem no homologado (sin producto ni genérico), con disponible entre
     * 1 y 1.000 y nada asignado, cargado hoy. Saldo para asignar = disponible − asignado
     * (ej. 250 − 0 = 250); al no tener genérico no suma al saldo de ningún código genérico.
     */
    public function definition(): array
    {
        return [
            // Código de ítem del ERP, único entre 100.000 y 99.999.999 (rango amplio para unique()).
            'item' => (string) fake()->unique()->numberBetween(100000, 99999999),
            'product_name' => fake()->words(3, true),
            'product_id' => null,
            'generic_code' => null,
            'available_quantity' => fake()->numberBetween(1, 1000),
            'assigned_quantity' => 0,
            'cut_off_date' => now()->toDateString(),
        ];
    }
}
