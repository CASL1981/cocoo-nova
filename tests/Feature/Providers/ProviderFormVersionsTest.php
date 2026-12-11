<?php

use App\Actions\Providers\ManageProviderVersionLines;
use App\Actions\Providers\ProviderWorkflow;
use App\Actions\Providers\SaveProviderVersion;
use App\Actions\Signatures\RecordElectronicSignature;
use App\Enums\IdentityDocumentType;
use App\Enums\PepType;
use App\Enums\ProviderScope;
use App\Enums\SignatureStep;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de los formatos vigentes: FO-300-01 V10 (natural) y FO-300-37 V11 (jurídica).
 */

/** Datos del formulario de la versión, con cambios. */
function versionData(ProviderVersion $version, array $changes = []): array
{
    return [...$version->fresh()->only(ProviderVersion::FORM_FIELDS), ...$changes];
}

it('en natural la persona PEP con quien tiene relación es una fila del grupo familiar marcada como PEP', function (): void {
    $version = ProviderVersion::factory()->for(Provider::factory()->natural())->create(['has_pep_relationship' => true]);
    ProviderLinkage::factory()->scope(ProviderScope::Administrative)->active()->create(['provider_id' => $version->provider_id]);
    $lines = app(ManageProviderVersionLines::class);
    $actor = actingAsAdmin();

    $relative = ['document_type' => IdentityDocumentType::CitizenshipCard->value, 'identification' => '123456', 'name' => 'Ana Pérez', 'relationship' => 'Hermano(a)'];

    // Sin un familiar marcado como PEP no se puede enviar.
    $lines->addPepRelative($version, [...$relative, 'is_pep' => false, 'public_office' => 'Ignorado']);
    expect(fn () => app(ProviderWorkflow::class)->submit($version->fresh(), $actor))->toThrow(ValidationException::class);
    expect($version->pepRelatives()->first()->public_office)->toBeNull();

    $lines->addPepRelative($version, [...$relative, 'name' => 'Juan Pérez', 'is_pep' => true, 'public_office' => 'Concejal', 'pep_ends_on' => null]);
    app(ProviderWorkflow::class)->submit($version->fresh(), $actor);

    expect($version->fresh()->submitted_at)->not->toBeNull()
        ->and($version->pepRelatives()->where('is_pep', true)->value('public_office'))->toBe('Concejal');
});

it('la actualización del año siguiente copia el contenido pero deja en blanco las cifras financieras y las firmas', function (): void {
    $signer = actingAsAdmin();

    $this->travelTo(now()->setDate(2026, 3, 18));
    $previous = ProviderVersion::factory()->approved()->pep()->create([
        'monthly_income' => 80000000, 'other_income' => 1500000, 'other_income_activity' => 'Arriendos', 'other_activity_income' => 300000,
        'total_assets' => 900000000, 'total_liabilities' => 300000000, 'total_equity' => 600000000,
        'has_foreign_accounts' => true, 'foreign_account_bank' => 'Bank of Test', 'foreign_account_type' => 'Corriente',
        'submitted_by' => $signer->id, 'submitted_at' => now(), 'submitted_position' => 'Auxiliar de Compras',
        'verified_by' => $signer->id, 'verified_at' => now(), 'verified_position' => 'Coordinador de Compras', 'verification_observations' => 'OK',
        'compliance_by' => $signer->id, 'compliance_at' => now(), 'compliance_position' => 'Oficial de cumplimiento',
        'management_by' => $signer->id, 'management_position' => 'Gerente', 'management_in_system' => true,
        'management_signed_on' => now()->toDateString(), 'management_registered_at' => now(), 'management_observations' => 'Aprobado',
    ]);
    ProviderLinkage::factory()->scope(ProviderScope::Administrative)->active()->create(['provider_id' => $previous->provider_id]);
    $previous->shareholders()->create(['document_type' => 'CC', 'identification' => '55667788', 'name' => 'Carlos Díaz', 'ownership_percentage' => 60]);
    app(RecordElectronicSignature::class)->execute($previous, SignatureStep::Verify, $signer);

    // 2027: actualización anual.
    $this->travelTo(now()->setDate(2027, 3, 1));
    $draft = app(ProviderWorkflow::class)->startUpdate($previous->provider);

    expect($draft->number)->toBe(2)
        ->and($draft->isDraft())->toBeTrue()
        // Las cifras financieras son del año anterior: se diligencian de nuevo.
        ->and($draft->only(ProviderVersion::FINANCIAL_FIELDS))->each->toBeNull()
        // El resto del contenido se copia (incluida la cuenta en el exterior).
        ->and($draft->name)->toBe($previous->name)
        ->and($draft->foreign_account_bank)->toBe('Bank of Test')
        ->and($draft->shareholders()->count())->toBe(1)
        // Ninguna firma del año anterior.
        ->and($draft->only(array_keys(ProviderVersion::REVIEW_RESET)))->each->toBeNull()
        ->and($draft->approved_at)->toBeNull()
        ->and($draft->signatures()->count())->toBe(0)
        // El año anterior sigue vigente e intacto hasta aprobar el nuevo.
        ->and($previous->provider->fresh()->current_version_id)->toBe($previous->id)
        ->and($previous->fresh()->management_position)->toBe('Gerente')
        ->and($previous->fresh()->monthly_income)->toBe('80000000.00');

    // No se envía a verificación sin las cifras del año.
    expect(fn () => app(ProviderWorkflow::class)->submit($draft, $signer))->toThrow(ValidationException::class, 'información financiera');

    $draft->update(['monthly_income' => 95000000, 'total_assets' => 1000000000, 'total_liabilities' => 350000000, 'total_equity' => 650000000]);
    app(ProviderWorkflow::class)->submit($draft->fresh(), $signer);

    expect($draft->fresh()->status->value)->toBe('verification');
});

it('en jurídica el grupo familiar no guarda Es PEP ni cargo', function (): void {
    $version = ProviderVersion::factory()->create();

    $relative = app(ManageProviderVersionLines::class)->addPepRelative($version, [
        'document_type' => 'CC', 'identification' => '123', 'name' => 'Ana Pérez', 'relationship' => 'Hijo(a)',
        'is_pep' => true, 'public_office' => 'Alcaldesa', 'pep_ends_on' => '2025-01-01',
    ]);

    expect($relative->is_pep)->toBeFalse()->and($relative->public_office)->toBeNull()->and($relative->pep_ends_on)->toBeNull();
});

it('limpia los datos que no aplican: cuenta en el exterior, tipo de PEP y relación PEP en natural', function (): void {
    $version = ProviderVersion::factory()->for(Provider::factory()->natural())->create();

    $saved = app(SaveProviderVersion::class)->execute(versionData($version, [
        'has_foreign_accounts' => false, 'foreign_account_bank' => 'Banco X', 'foreign_account_type' => 'Ahorros',
        'declares_pep' => false, 'pep_type' => PepType::National->value,
        'has_pep_relationship' => true, 'pep_relation_name' => 'Solo aplica a jurídica',
        'accepts_risk_bureau' => true, 'other_activity_income' => 1000,
    ]), [], ProviderScope::Administrative, $version);

    expect($saved->foreign_account_bank)->toBeNull()
        ->and($saved->foreign_account_type)->toBeNull()
        ->and($saved->pep_type)->toBeNull()
        ->and($saved->pep_relation_name)->toBeNull()
        ->and($saved->accepts_risk_bureau)->toBeTrue()
        ->and($saved->other_activity_income)->toBeNull()
        ->and($saved->is_pep)->toBeTrue();

    // En jurídica centrales de riesgo no existe (V11) y sí los ingresos de otra actividad.
    $legal = ProviderVersion::factory()->create();
    $savedLegal = app(SaveProviderVersion::class)->execute(versionData($legal, [
        'accepts_risk_bureau' => true, 'other_activity_income' => 2500000, 'declares_pep' => true, 'pep_type' => PepType::Foreign->value,
    ]), [], ProviderScope::Commercial, $legal);

    expect($savedLegal->accepts_risk_bureau)->toBeFalse()
        ->and($savedLegal->other_activity_income)->toBe('2500000.00')
        ->and($savedLegal->pep_type)->toBeNull();
});
