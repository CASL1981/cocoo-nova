<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\IdentityDocumentType;
use App\Enums\PersonType;
use App\Enums\RiskLevel;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Tercero proveedor (persona jurídica por defecto) sin versión vigente (tabla `providers`).
 * Sin versión vigente ni datos del FO-300-01 se comporta como proveedor "básico" (Sin FO-300-01).
 * Para un proveedor aprobado con su formulario usar ProviderVersionFactory::approved().
 * No crea vinculaciones: usar ProviderLinkageFactory.
 *
 * @extends Factory<Provider>
 */
final class ProviderFactory extends Factory
{
    /**
     * Estado por defecto: persona jurídica con NIT, riesgo Bajo y no PEP.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'person_type' => PersonType::Legal,
            'document_type' => IdentityDocumentType::Nit,
            // NIT ficticio de 9 dígitos sin dígito de verificación (como se guarda `identification`),
            // en el rango 800.000.000–999.999.999 típico de personas jurídicas (200 millones de valores).
            'identification' => (string) fake()->unique()->numberBetween(800000000, 999999999),
            // Nombre en mayúsculas con sufijo societario (ej. "ACME LTD SAS").
            'name' => mb_strtoupper(fake()->company()).' SAS',
            'risk_level' => RiskLevel::Low,
            'is_pep' => false,
        ];
    }

    /**
     * Persona natural con cédula de 8 dígitos (10.000.000–99.999.999) y riesgo Medio.
     * La cédula no se cruza con los NIT del estado por defecto (rangos distintos).
     */
    public function natural(): static
    {
        return $this->state(fn () => [
            'person_type' => PersonType::Natural,
            'document_type' => IdentityDocumentType::CitizenshipCard,
            'identification' => (string) fake()->unique()->numberBetween(10000000, 99999999),
            'name' => mb_strtoupper(fake()->name()),
            'risk_level' => RiskLevel::Medium,
        ]);
    }
}
