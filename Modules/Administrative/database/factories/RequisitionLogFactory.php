<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionLog;

/**
 * Fábrica del historial de una requisición (tabla `administrative_requisition_logs`).
 *
 * @extends Factory<RequisitionLog>
 */
final class RequisitionLogFactory extends Factory
{
    protected $model = RequisitionLog::class;

    /**
     * Estado por defecto: evento "created" (valor crudo de RequisitionLogAction) de una requisición nueva.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'requisition_id' => Requisition::factory(),
            'action' => 'created',
        ];
    }
}
