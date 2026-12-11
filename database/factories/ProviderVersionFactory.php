<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PersonType;
use App\Enums\ProviderRequestType;
use App\Enums\ProviderVersionStatus;
use App\Enums\RiskLevel;
use App\Models\Provider;
use App\Models\ProviderVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Versión del formato FO-300-01 en Borrador con los datos mínimos del tercero y las
 * declaraciones obligatorias aceptadas (lista para enviar a verificación).
 * Tabla `provider_versions`. No crea contactos, accionistas, anexos ni vinculaciones.
 *
 * @extends Factory<ProviderVersion>
 */
final class ProviderVersionFactory extends Factory
{
    /**
     * Estado por defecto: versión número 1, solicitud de Vinculación, en Borrador.
     * Tipo de persona, documento, identificación, nombre y riesgo se copian del proveedor
     * (los closures se evalúan después de crear `provider_id`, por eso pueden consultarlo).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider_id' => Provider::factory(),
            // Primera versión del proveedor; las pruebas con varias versiones fijan el número.
            'number' => 1,
            'request_type' => ProviderRequestType::Linkage,
            'status' => ProviderVersionStatus::Draft,
            'person_type' => fn (array $attributes) => self::provider($attributes)->person_type,
            'document_type' => fn (array $attributes) => self::provider($attributes)->document_type,
            'identification' => fn (array $attributes) => self::provider($attributes)->identification,
            'name' => fn (array $attributes) => self::provider($attributes)->name,
            'risk_level' => fn (array $attributes) => self::provider($attributes)->risk_level,
            'is_pep' => false,
            'email' => fake()->unique()->safeEmail(),
            // Celular ficticio de 10 dígitos con prefijo 300 (ej. "3004821937").
            'phone' => fake()->numerify('300#######'),
            'address' => fake()->streetAddress(),
            // Ingresos mensuales en pesos entre $1.000.000 y $90.000.000 (cifra financiera que exige submit).
            'monthly_income' => fake()->numberBetween(1000000, 90000000),
            // Activos, pasivos y patrimonio solo aplican a persona jurídica (obligatorios para enviar).
            // Cuadran con la ecuación contable: activos 900.000.000 = pasivos 300.000.000 + patrimonio 600.000.000.
            'total_assets' => fn (array $attributes) => self::isLegal($attributes) ? 900000000 : null,
            'total_liabilities' => fn (array $attributes) => self::isLegal($attributes) ? 300000000 : null,
            'total_equity' => fn (array $attributes) => self::isLegal($attributes) ? 600000000 : null,
            // Declaraciones obligatorias del formato aceptadas.
            'accepts_truthfulness' => true,
            'accepts_data_processing' => true,
            'accepts_information_received' => true,
            'accepts_funds_origin' => true,
        ];
    }

    /** Fija el estado de la versión sin tocar el proveedor (ej. Enviada, Rechazada). */
    public function status(ProviderVersionStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    /**
     * Versión aprobada que además queda como vigente del proveedor: tras crearla actualiza
     * `providers.current_version_id` y `next_update_on` = hoy + 1 año (regla anual del FO-300-01;
     * ej. aprobada el 2026-12-10 → próxima actualización 2027-12-10). No crea firmas de aprobación.
     */
    public function approved(): static
    {
        return $this->state(fn () => ['status' => ProviderVersionStatus::Approved, 'approved_at' => now()])
            ->afterCreating(function (ProviderVersion $version): void {
                $version->provider->update([
                    'current_version_id' => $version->id,
                    'next_update_on' => now()->addYear()->toDateString(),
                ]);
            });
    }

    /**
     * Versión de un PEP: declara cargo público ("Alcalde" desde 2024-01-01), queda marcada como
     * PEP y con riesgo Alto, que es lo que calcularía SaveProviderVersion. Solo cambia la versión,
     * no el resumen `is_pep`/`risk_level` del proveedor.
     */
    public function pep(): static
    {
        return $this->state(fn () => ['declares_pep' => true, 'public_office' => 'Alcalde', 'pep_starts_on' => '2024-01-01', 'is_pep' => true,
            'risk_level' => RiskLevel::High]);
    }

    /**
     * Proveedor de la versión, para copiar su identificación.
     *
     * @param  array<string, mixed>  $attributes
     */
    private static function provider(array $attributes): Provider
    {
        return Provider::query()->whereKey($attributes['provider_id'])->firstOrFail();
    }

    /**
     * Indica si la versión es de persona jurídica; acepta el enum o su valor en texto.
     *
     * @param  array<string, mixed>  $attributes
     */
    private static function isLegal(array $attributes): bool
    {
        $personType = $attributes['person_type'] ?? null;

        return ($personType instanceof PersonType ? $personType : PersonType::tryFrom((string) $personType)) === PersonType::Legal;
    }
}
