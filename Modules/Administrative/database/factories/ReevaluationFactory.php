<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use App\Enums\ProviderScope;
use App\Models\ProviderLinkage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Reevaluation;

/**
 * Fábrica de reevaluaciones FO-400-38 (tabla `administrative_reevaluations`).
 *
 * No copia los criterios activos a ReevaluationItem (eso lo hace ReevaluationWorkflow::create):
 * la reevaluación de fábrica nace sin ítems.
 *
 * @extends Factory<Reevaluation>
 */
final class ReevaluationFactory extends Factory
{
    protected $model = Reevaluation::class;

    /**
     * Estado por defecto: Borrador del año en curso, evaluado hoy, sobre una vinculación
     * Administrativa Activa nueva (una por vinculación y año: con una vinculación nueva no choca).
     * La vinculación no tiene criterio FO-400-37 de impacto Alto; si la prueba lo necesita, lo asigna.
     *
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
