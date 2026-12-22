<?php

declare(strict_types=1);

namespace Modules\Sales\Database\Factories;

use App\Enums\IdentityDocumentType;
use App\Enums\PersonType;
use App\Enums\RiskLevel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Sales\App\Enums\CustomerChannel;
use Modules\Sales\App\Enums\CustomerLinkedBy;
use Modules\Sales\App\Enums\CustomerStatus;
use Modules\Sales\App\Models\Customer;

/**
 * Cliente persona jurídica Pendiente con datos ficticios. El listado de precio y el segmento son textos libres
 * (en pantalla salen de Características).
 *
 * @extends Factory<Customer>
 */
final class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'person_type' => PersonType::Legal,
            'document_type' => IdentityDocumentType::Nit,
            'identification' => (string) fake()->unique()->numberBetween(800000000, 999999999),
            'name' => mb_strtoupper(fake()->company()),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('300#######'),
            'address' => fake()->streetAddress(),
            'is_associate' => false,
            'linked_by' => CustomerLinkedBy::Company,
            'linker_name' => null,
            'price_list' => 'Lista general',
            'channel' => CustomerChannel::Commercial,
            'commercial_segment' => 'Ambulatorio',
            'status' => CustomerStatus::Pending,
            'risk_level' => RiskLevel::Low,
            'is_pep' => false,
        ];
    }

    /** Cliente persona natural con cédula (riesgo medio). */
    public function natural(): static
    {
        return $this->state(fn () => [
            'person_type' => PersonType::Natural,
            'document_type' => IdentityDocumentType::CitizenshipCard,
            'identification' => (string) fake()->unique()->numberBetween(10000000, 1199999999),
            'name' => mb_strtoupper(fake()->name()),
            'risk_level' => RiskLevel::Medium,
        ]);
    }

    /** Asociado de la cooperativa: siempre PEP y riesgo alto. */
    public function associate(): static
    {
        return $this->state(fn () => ['is_associate' => true, 'is_pep' => true, 'risk_level' => RiskLevel::High]);
    }

    public function active(): static
    {
        return $this->state(fn () => ['status' => CustomerStatus::Active]);
    }
}
