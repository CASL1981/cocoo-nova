<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionLog;

/**
 * @extends Factory<RequisitionLog>
 */
final class RequisitionLogFactory extends Factory
{
    protected $model = RequisitionLog::class;

    /**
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
