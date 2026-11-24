<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\PriceList;

/**
 * @extends Factory<PriceList>
 */
final class PriceListFactory extends Factory
{
    protected $model = PriceList::class;

    /**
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
