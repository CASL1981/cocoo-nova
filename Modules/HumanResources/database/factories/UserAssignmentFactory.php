<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\UserAssignment;

/**
 * @extends Factory<UserAssignment>
 */
final class UserAssignmentFactory extends Factory
{
    protected $model = UserAssignment::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'employee_id' => Employee::factory(),
            'started_at' => now(),
            'ended_at' => null,
            'reason' => UserAssignment::REASON_LINK,
        ];
    }
}
