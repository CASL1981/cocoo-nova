<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Vinculación comercial pendiente de un proveedor (tabla `provider_linkages`): la fila de los
 * listados de proveedores por proceso.
 *
 * @extends Factory<ProviderLinkage>
 */
final class ProviderLinkageFactory extends Factory
{
    /**
     * Estado por defecto: vinculación Comercial, Pendiente, con segmento "Fabricante".
     * No asigna criterio de evaluación FO-400-37 (las administrativas lo llevan en la app;
     * las pruebas que lo necesiten lo indican).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider_id' => Provider::factory(),
            'scope' => ProviderScope::Commercial,
            'status' => ProviderLinkageStatus::Pending,
            // La vinculación comercial siempre lleva su segmento (obligatorio desde el 2026-12-09).
            // Se calcula con el scope ya resuelto (enum o texto): Comercial → "Fabricante",
            // Administrativa → null. Así scope(Administrative) no deja un segmento sobrante.
            'commercial_segment' => fn (array $attributes) => ProviderScope::tryFrom($attributes['scope'] instanceof ProviderScope ? $attributes['scope']->value : (string) $attributes['scope']) === ProviderScope::Commercial
                ? 'Fabricante' : null,
        ];
    }

    /** Proceso de la vinculación (Administrativo o Comercial). */
    public function scope(ProviderScope $scope): static
    {
        return $this->state(fn () => ['scope' => $scope]);
    }

    /** Vinculación Activa, aprobada ahora (sin aprobador registrado). */
    public function active(): static
    {
        return $this->state(fn () => ['status' => ProviderLinkageStatus::Active, 'approved_at' => now()]);
    }
}
