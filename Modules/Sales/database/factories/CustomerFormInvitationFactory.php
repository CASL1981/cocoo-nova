<?php

declare(strict_types=1);

namespace Modules\Sales\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Sales\App\Models\CustomerFormInvitation;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * Fábrica de enlaces del cliente (tabla sales_customer_form_invitations). Nace vigente (vence en 15 días) con un token
 * al azar del que solo se guarda la huella; para probar la página pública usar withToken().
 *
 * @extends Factory<CustomerFormInvitation>
 */
final class CustomerFormInvitationFactory extends Factory
{
    protected $model = CustomerFormInvitation::class;

    /** Estado por defecto: enviado, sin abrir y vigente. */
    public function definition(): array
    {
        return [
            'customer_version_id' => CustomerVersion::factory(),
            'email' => fake()->unique()->safeEmail(),
            'token_hash' => CustomerFormInvitation::hashToken(Str::random(64)),
            'expires_at' => now()->addDays(CustomerFormInvitation::VALIDITY_DAYS),
        ];
    }

    /** Fija el token del enlace (para abrir la página pública con él). */
    public function withToken(string $token): static
    {
        return $this->state(['token_hash' => CustomerFormInvitation::hashToken($token)]);
    }

    /** Enlace vencido. */
    public function expired(): static
    {
        return $this->state(['expires_at' => now()->subDay()]);
    }
}
