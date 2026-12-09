<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use App\Enums\ProviderScope;
use App\Models\ProviderLinkage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Reevaluation;

/**
 * @extends Factory<Reevaluation>
 */
final class ReevaluationFactory extends Factory
{
    protected $model = Reevaluation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider_linkage_id' => ProviderLinkage::factory()->scope(ProviderScope::Administrative)->active(),
            'year' => (int) now()->year,
            'evaluated_on' => now()->toDateString(),
            'supply_type' => 'service',
            'supply_description' => 'Servicio de prueba',
            'status' => 'draft',
        ];
    }
}
