<?php

declare(strict_types=1);

namespace App\Support\Reports;

use App\Enums\PersonType;
use App\Enums\ProviderContactRole;
use App\Enums\ProviderScope;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use App\Models\ProviderVersionDocument;
use Illuminate\Support\Collection;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * Reporte "Proveedores: información completa" (2026-12-14): una fila por vinculación no eliminada del proceso con
 * todos los datos del FO-300-01 del proveedor en una sola tabla, más hojas de contactos y accionistas para el Excel.
 *
 * Formato de referencia de cada proveedor: el vigente o, si no tiene, el último aprobado (vencido o histórico del
 * sistema anterior). Sin ninguno (proveedor básico) se usan sus datos básicos y las columnas del formato quedan vacías.
 * Las columnas sensibles (cifras financieras, PEP, grupo de protección) solo se llenan con $withSensitive.
 */
final class ProviderInformationReport
{
    /** Relaciones del formato de referencia que usa el reporte. */
    private const VERSION_RELATIONS = ['contacts', 'shareholders', 'documents', 'economicActivity', 'department', 'municipality', 'country'];

    /** @var array<string, Collection<int, ProviderLinkage>> vinculaciones ya consultadas, por proceso */
    private array $linkages = [];

    /**
     * Filas del reporte. Llaves = columnas de la pantalla y del Excel (ver columns() del componente).
     *
     * @return list<array<string, mixed>>
     */
    public function rows(ProviderScope $scope, bool $withSensitive): array
    {
        return array_values($this->linkages($scope)->map(fn (ProviderLinkage $linkage): array => $this->row($linkage, $scope, $withSensitive))->all());
    }

    /**
     * Contactos de los formatos de referencia, una fila por contacto (hoja "Contactos" del Excel).
     *
     * @param  list<int>  $linkageIds  vinculaciones que quedaron tras los filtros de la pantalla
     * @return list<list<mixed>>
     */
    public function contactRows(ProviderScope $scope, array $linkageIds): array
    {
        return array_values($this->linkages($scope)->whereIn('id', $linkageIds)->flatMap(function (ProviderLinkage $linkage): array {
            $provider = $linkage->provider;

            return $this->sourceVersion($provider)?->contacts->map(fn ($contact): array => [
                $provider->identification, $provider->name, $contact->role->label(), $contact->name, $contact->job_title, $contact->phone, $contact->email,
            ])->all() ?? [];
        })->all());
    }

    /**
     * Accionistas de los formatos de referencia, una fila por accionista (hoja "Accionistas" del Excel).
     *
     * @param  list<int>  $linkageIds
     * @return list<list<mixed>>
     */
    public function shareholderRows(ProviderScope $scope, array $linkageIds): array
    {
        return array_values($this->linkages($scope)->whereIn('id', $linkageIds)->flatMap(function (ProviderLinkage $linkage): array {
            $provider = $linkage->provider;

            return $this->sourceVersion($provider)?->shareholders->map(fn ($shareholder): array => [
                $provider->identification, $provider->name, $shareholder->document_type->value, $shareholder->identification, $shareholder->name,
                (float) $shareholder->ownership_percentage, $shareholder->legal_representative_name, $shareholder->legal_representative_identification,
            ])->all() ?? [];
        })->all());
    }

    /** @return Collection<int, ProviderLinkage> */
    private function linkages(ProviderScope $scope): Collection
    {
        $relations = collect(self::VERSION_RELATIONS)->flatMap(fn (string $relation): array => [
            "provider.currentVersion.{$relation}", "provider.latestApprovedVersion.{$relation}",
        ])->all();

        return $this->linkages[$scope->value] ??= ProviderLinkage::query()
            ->where('scope', $scope)
            ->with(['evaluationCriterion', 'provider.municipality.parent', 'provider.openVersion.latestInvitation', ...$relations])
            ->get();
    }

    /** Formato de referencia: el vigente o el último aprobado. */
    private function sourceVersion(Provider $provider): ?ProviderVersion
    {
        return $provider->currentVersion ?? $provider->latestApprovedVersion;
    }

    /** @return array<string, mixed> */
    private function row(ProviderLinkage $linkage, ProviderScope $scope, bool $withSensitive): array
    {
        $provider = $linkage->provider;
        $version = $this->sourceVersion($provider);
        $isLegal = $provider->person_type === PersonType::Legal;
        $invitation = $provider->openVersion?->latestInvitation?->setRelation('version', $provider->openVersion);
        $documents = $version->documents ?? collect();
        $reference = $version?->submitted_at;

        $row = [
            'key' => $linkage->id,
            'linkage_id' => $linkage->id,
            'identification' => $provider->identification,
            'document_type' => $provider->document_type->value,
            'name' => $provider->name,
            'person_type' => $provider->person_type->label(),
            'linkage_status' => $linkage->status->label(),
            'form_status' => $provider->formStatus()->label(),
            'form_year' => $version ? (string) $version->created_at->year : null,
            'approved_on' => $version?->approved_at?->format('Y-m-d'),
            'next_update_on' => $provider->next_update_on?->format('Y-m-d'),
            'risk' => $provider->risk_level?->label(),
            'pep' => $provider->is_pep ? 'Sí' : 'No',
            ...($scope === ProviderScope::Commercial ? ['segment' => $linkage->commercial_segment] : []),
            ...(EvaluationCriterion::requiredFor($scope) ? [
                'criterion' => $linkage->evaluationCriterion->description ?? 'Sin criterio',
                'impact' => $linkage->evaluationCriterion?->impact->label(),
            ] : []),
            'payment_condition' => $linkage->payment_condition,
            'payment_term' => $linkage->payment_term,
            'department' => $version?->department->name ?? $provider->municipality?->parent?->name,
            'municipality' => $version?->municipality->name ?? $provider->municipality?->name,
            'address' => $version->address ?? $provider->address,
            'phone' => $version->phone ?? $provider->phone,
            'email' => $version->email ?? $provider->email,
            'legal_representative' => $isLegal ? $version?->legal_representative_name : null,
            'legal_representative_identification' => $isLegal ? $version?->legal_representative_identification : null,
            'economic_activity' => $version?->economicActivity ? $version->economicActivity->code.' - '.$version->economicActivity->description : null,
            'tax_regime' => $version?->tax_regime,
            'company_type' => $isLegal ? $version?->company_type : null,
            ...$this->contactColumns($version),
            'shareholders' => $version?->shareholders->map(fn ($shareholder): string => sprintf('%s (%s) %s %%', $shareholder->name,
                $shareholder->identification, rtrim(rtrim(number_format((float) $shareholder->ownership_percentage, 2, ',', '.'), '0'), ',')))->join('; '),
            'documents' => $documents->map(fn (ProviderVersionDocument $document): string => $document->type
                .($document->issued_on ? ' ('.$document->issued_on->format('Y-m-d').')' : '')
                .($document->isExpired($reference) ? ' · vencido' : ''))->join('; '),
            'documents_expired' => $documents->contains(fn (ProviderVersionDocument $document): bool => $document->isExpired($reference)) ? 'Sí' : 'No',
            'invitation' => $invitation?->status()->label(),
        ];

        if (! $withSensitive) {
            return $row;
        }

        return [
            ...$row,
            'monthly_income' => $this->amount($version?->monthly_income),
            'other_income' => $this->amount($version?->other_income),
            'total_assets' => $isLegal ? $this->amount($version?->total_assets) : null,
            'total_liabilities' => $isLegal ? $this->amount($version?->total_liabilities) : null,
            'total_equity' => $isLegal ? $this->amount($version?->total_equity) : null,
            'pep_detail' => $this->pepDetail($version),
            'protection_groups' => $isLegal ? null : $version?->protectionGroupsLabel(),
        ];
    }

    /**
     * Una columna por rol de contacto: "Nombre · Cargo · Teléfono · Correo" (vacío si no lo diligenció).
     *
     * @return array<string, string|null>
     */
    private function contactColumns(?ProviderVersion $version): array
    {
        return collect(ProviderContactRole::cases())->mapWithKeys(function (ProviderContactRole $role) use ($version): array {
            $contact = $version?->contacts->first(fn ($contact): bool => $contact->role === $role);
            $text = $contact ? collect([$contact->name, $contact->job_title, $contact->phone, $contact->email])->filter()->join(' · ') : null;

            return ['contact_'.$role->value => $text ?: null];
        })->all();
    }

    /** Cifra del formato como número (el cast decimal entrega texto; en Excel debe quedar numérica). */
    private function amount(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }

    /** Resumen PEP del formato: recursos públicos, cargo público y relación con un PEP. */
    private function pepDetail(?ProviderVersion $version): ?string
    {
        if ($version === null) {
            return null;
        }

        return collect([
            $version->manages_public_resources ? 'Administra recursos públicos' : null,
            $version->declares_pep ? 'PEP: '.($version->public_office ?? 'cargo sin informar') : null,
            $version->has_pep_relationship ? 'Relación con PEP'.($version->pep_relation_name ? ': '.$version->pep_relation_name : '') : null,
        ])->filter()->join(' · ') ?: null;
    }

    /**
     * Encabezados de la hoja de contactos.
     *
     * @return list<string>
     */
    public static function contactHeadings(): array
    {
        return ['Identificación', 'Proveedor', 'Rol', 'Nombre', 'Cargo', 'Teléfono', 'Correo'];
    }

    /**
     * Encabezados de la hoja de accionistas.
     *
     * @return list<string>
     */
    public static function shareholderHeadings(): array
    {
        return ['Identificación', 'Proveedor', 'Tipo de documento', 'Documento del accionista', 'Accionista', '% participación',
            'Representante legal del accionista', 'Identificación del representante'];
    }
}
