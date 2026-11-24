<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;

/**
 * @extends Factory<Requisition>
 */
final class RequisitionFactory extends Factory
{
    protected $model = Requisition::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'period_id' => Period::factory(),
            'user_id' => User::factory(),
            'category' => 'Papelería',
            'type' => 'ordinary',
            'status' => 'draft',
        ];
    }
}
