<?php

declare(strict_types=1);

namespace Modules\Sales\Database\Factories;

use App\Enums\RiskLevel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Sales\App\Enums\CustomerRequestType;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * Borrador de vinculación con los datos básicos de su cliente (ficticios). Las listas del formulario quedan
 * vacías: las pruebas que lo necesitan las diligencian con el formulario.
 *
 * @extends Factory<CustomerVersion>
 */
final class CustomerVersionFactory extends Factory
{
    protected $model = CustomerVersion::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'number' => 1,
            'request_type' => CustomerRequestType::Linkage,
            'status' => CustomerVersionStatus::Draft,
            'person_type' => fn (array $attributes) => Customer::query()->findOrFail($attributes['customer_id'])->person_type,
            'document_type' => fn (array $attributes) => Customer::query()->findOrFail($attributes['customer_id'])->document_type,
            'identification' => fn (array $attributes) => Customer::query()->findOrFail($attributes['customer_id'])->identification,
            'name' => fn (array $attributes) => Customer::query()->findOrFail($attributes['customer_id'])->name,
            'email' => fake()->safeEmail(),
            'phone' => fake()->numerify('300#######'),
            'address' => fake()->streetAddress(),
            'monthly_income' => '5000000',
            'is_pep' => false,
            'risk_level' => RiskLevel::Low,
        ];
    }

    /** Versión enviada a verificación (ya no editable). */
    public function submitted(): static
    {
        return $this->state(fn () => ['status' => CustomerVersionStatus::Verification]);
    }
}
