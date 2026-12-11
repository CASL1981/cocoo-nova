<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\PriceList;

/**
 * Fábrica de listas de precios de proveedores (tabla `administrative_price_lists`), sin precios.
 *
 * @extends Factory<PriceList>
 */
final class PriceListFactory extends Factory
{
    protected $model = PriceList::class;

    /**
     * Estado por defecto: lista Activa de un proveedor nuevo, vigente todo el año en curso
     * (ej. 2026-01-01 a 2026-12-31), así que sus precios son editables y cubren la fecha de hoy.
     * Dos listas activas del mismo proveedor con este estado se cruzan: SavePriceList lo rechaza,
     * pero la fábrica no lo valida.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider_id' => Provider::factory(),
            'name' => 'LISTA DE PRUEBA '.fake()->unique()->numerify('#####'),
            'valid_from' => now()->startOfYear()->toDateString(),
            'valid_to' => now()->endOfYear()->toDateString(),
            'status' => 'active',
        ];
    }
}
