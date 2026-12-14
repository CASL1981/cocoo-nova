<?php

declare(strict_types=1);

namespace App\Support\Reports;

use App\Enums\PersonType;
use App\Enums\ProviderScope;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use Carbon\CarbonImmutable;

/**
 * Reporte de terceros PEP (2026-12-14): una fila por persona expuesta políticamente o relacionada con un PEP que
 * aparece en el FO-300-01 de cada proveedor (administrativo o comercial).
 *
 * Formato de referencia: el que está en trámite o, si no hay, el vigente o el último aprobado. Tipos de fila:
 * - "Proveedor PEP": se declara PEP (natural = la persona; jurídica = su representante legal).
 * - "Administra recursos públicos": administra recursos públicos sin declararse PEP (mismo firmante que arriba).
 * - "Relacionado con PEP": persona PEP con la que se relaciona una persona jurídica (datos pep_relation_*).
 * - "Familiar PEP": fila del grupo familiar marcada como PEP (persona natural).
 * Solo incluye proveedores con alguna vinculación no eliminada en los procesos recibidos.
 */
final class ProviderPepReport
{
    /**
     * Filas del reporte para los procesos que el usuario puede consultar.
     *
     * @param  list<ProviderScope>  $scopes
     * @return list<array<string, mixed>>
     */
    public function rows(array $scopes): array
    {
        if ($scopes === []) {
            return [];
        }

        $versionRelations = ['pepRelatives', 'complianceOfficer'];

        return array_values(Provider::query()
            ->whereHas('linkages', fn ($query) => $query->whereIn('scope', $scopes))
            ->with([
                'linkages' => fn ($query) => $query->whereIn('scope', $scopes),
                ...collect(['openVersion', 'currentVersion', 'latestApprovedVersion'])
                    ->flatMap(fn (string $version): array => array_map(fn (string $relation): string => "{$version}.{$relation}", $versionRelations))->all(),
            ])
            ->orderBy('name')
            ->get()
            ->flatMap(fn (Provider $provider): array => $this->providerRows($provider))
            ->all());
    }

    /** @return list<array<string, mixed>> */
    private function providerRows(Provider $provider): array
    {
        $version = $provider->openVersion ?? $provider->currentVersion ?? $provider->latestApprovedVersion;

        if ($version === null) {
            return [];
        }

        $isLegal = $provider->person_type === PersonType::Legal;
        $signer = $isLegal
            ? [$version->legal_representative_name, $version->legal_representative_identification, 'Representante legal']
            : [$provider->name, $provider->identification, null];
        $persons = [];

        if ($version->declares_pep || $version->manages_public_resources) {
            $persons[] = [
                'type' => $version->declares_pep ? 'Proveedor PEP' : 'Administra recursos públicos',
                'person' => $signer[0], 'person_identification' => $signer[1], 'relationship' => $signer[2],
                'public_office' => $version->public_office, 'starts_on' => $version->pep_starts_on, 'ends_on' => $version->pep_ends_on,
                'pep_type' => $version->pep_type?->label(),
            ];
        }

        if ($isLegal && $version->has_pep_relationship) {
            $persons[] = [
                'type' => 'Relacionado con PEP',
                'person' => $version->pep_relation_name, 'person_identification' => $version->pep_relation_identification,
                'relationship' => $version->pep_relation_relationship, 'public_office' => $version->pep_relation_office,
                'starts_on' => $version->pep_relation_starts_on, 'ends_on' => $version->pep_relation_ends_on, 'pep_type' => null,
            ];
        }

        if (! $isLegal) {
            foreach ($version->pepRelatives->where('is_pep', true) as $relative) {
                $persons[] = [
                    'type' => 'Familiar PEP',
                    'person' => $relative->name, 'person_identification' => $relative->identification, 'relationship' => $relative->relationship,
                    'public_office' => $relative->public_office, 'starts_on' => null, 'ends_on' => $relative->pep_ends_on, 'pep_type' => null,
                ];
            }
        }

        $linkage = $provider->linkages->first();

        return array_map(fn (array $person, int $index): array => [
            'key' => "{$provider->id}-{$index}",
            ...$person,
            'starts_on' => $this->date($person['starts_on']),
            'ends_on' => $this->date($person['ends_on']),
            'pep_until' => $this->pepUntil($person['ends_on']),
            'provider_identification' => $provider->identification,
            'provider_name' => $provider->name,
            'person_type' => $provider->person_type->label(),
            'processes' => $provider->linkages->map(fn (ProviderLinkage $linkage): string => $linkage->scope->label())->unique()->sort()->join(', '),
            'form' => $this->formLabel($version),
            'risk' => $provider->risk_level?->label(),
            'compliance' => $version->compliance_at
                ? $version->compliance_at->format('Y-m-d').' · '.($version->complianceOfficer?->fullName() ?? 'sin usuario')
                : 'Sin visto bueno',
            'linkage_id' => $linkage?->id,
            'show_route' => $linkage ? $linkage->scope->module().'.show' : null,
        ], $persons, array_keys($persons));
    }

    /** "V2 · En verificación · 2026", con el año en que se creó la versión. */
    private function formLabel(ProviderVersion $version): string
    {
        return "V{$version->number} · {$version->status->label()} · {$version->created_at->year}";
    }

    /**
     * Hasta cuándo se considera PEP: cargo sin fecha de fin = vigente; con fecha de fin, dos años después
     * (ProviderVersion::PEP_VALIDITY_YEARS, misma regla de SaveProviderVersion::evaluatePep).
     */
    private function pepUntil(mixed $endsOn): string
    {
        if ($endsOn === null) {
            return 'Vigente';
        }

        $until = CarbonImmutable::parse($endsOn)->addYears(ProviderVersion::PEP_VALIDITY_YEARS);

        return ($until->gte(today()) ? 'Hasta ' : 'Terminó ').$until->format('Y-m-d');
    }

    private function date(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value)->format('Y-m-d');
    }
}
