<?php

namespace Database\Factories;

use App\Models\ProviderFormInvitation;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Fábrica de enlaces del proveedor (tabla `provider_form_invitations`). Nace vigente (vence en 15 días) con un
 * token al azar del que solo se guarda la huella; para probar la página pública usar withToken().
 *
 * @extends Factory<ProviderFormInvitation>
 */
class ProviderFormInvitationFactory extends Factory
{
    /** Estado por defecto: enviado, sin abrir y vigente. */
    public function definition(): array
    {
        return [
            'provider_version_id' => ProviderVersion::factory(),
            'provider_linkage_id' => ProviderLinkage::factory(),
            'email' => fake()->unique()->safeEmail(),
            'token_hash' => ProviderFormInvitation::hashToken(Str::random(64)),
            'expires_at' => now()->addDays(ProviderFormInvitation::VALIDITY_DAYS),
        ];
    }

    /** Fija el token del enlace (para abrir la página pública con él). */
    public function withToken(string $token): static
    {
        return $this->state(['token_hash' => ProviderFormInvitation::hashToken($token)]);
    }

    /** Enlace vencido. */
    public function expired(): static
    {
        return $this->state(['expires_at' => now()->subDay()]);
    }
}
