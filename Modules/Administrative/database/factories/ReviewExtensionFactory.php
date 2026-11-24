<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use App\Models\Process;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\ReviewExtension;

/**
 * @extends Factory<ReviewExtension>
 */
final class ReviewExtensionFactory extends Factory
{
    protected $model = ReviewExtension::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'period_id' => Period::factory(),
            'review_process_id' => Process::factory(),
            'reason' => 'Incapacidad',
            'observations' => fake()->sentence(),
            'ends_on' => now()->addDays(3)->toDateString(),
        ];
    }
}
