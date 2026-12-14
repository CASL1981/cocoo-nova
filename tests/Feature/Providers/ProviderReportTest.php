<?php

use App\Enums\ProviderScope;
use App\Enums\RiskLevel;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use App\Settings\CompanySettings;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Reportes de proveedores (2026-12-14): información completa por proceso y terceros PEP.
 */

/** Proveedor jurídico con FO-300-01 vigente, un contacto, un accionista y su vinculación en el proceso. */
function reportProvider(ProviderScope $scope, array $version = []): ProviderLinkage
{
    $approved = ProviderVersion::factory()->approved()->create([
        'legal_representative_name' => 'Ana Ficticia Pérez', 'legal_representative_identification' => '10203040', ...$version,
    ]);
    $approved->contacts()->create(['role' => 'sales_representative', 'name' => 'Carlos Ventas', 'job_title' => 'Asesor', 'phone' => '3001112233', 'email' => 'ventas@ficticio.test']);
    $approved->shareholders()->create(['document_type' => 'CC', 'identification' => '55667788', 'name' => 'Socia Ficticia', 'ownership_percentage' => 60]);

    return ProviderLinkage::factory()->scope($scope)->active()->create(['provider_id' => $approved->provider_id]);
}

function setComplianceOfficer(int $userId): void
{
    $settings = app(CompanySettings::class);
    $settings->compliance_officer_id = $userId;
    $settings->save();
}

it('muestra la información completa de los proveedores del proceso, con contactos y accionistas en una celda', function (): void {
    $linkage = reportProvider(ProviderScope::Administrative);
    $other = reportProvider(ProviderScope::Commercial);

    Livewire::actingAs(userWith('administrative-providers-read'))
        ->test('administrative::pages.administrative-provider-report')
        ->assertOk()
        ->assertSee($linkage->provider->name)
        ->assertDontSee($other->provider->name)
        ->assertSee('Carlos Ventas · Asesor · 3001112233 · ventas@ficticio.test')
        ->assertSee('Socia Ficticia (55667788) 60 %')
        ->assertDontSee('Ingresos mensuales');
});

it('filtra en los encabezados sin tildes ni mayúsculas', function (): void {
    $first = reportProvider(ProviderScope::Commercial);
    $first->provider->update(['name' => 'DROGUERÍA SINÚ FICTICIA']);
    $second = reportProvider(ProviderScope::Commercial);

    Livewire::actingAs(userWith('commercial-providers-read'))
        ->test('shopping::pages.commercial-provider-report')
        ->set('filters.name', 'drogueria sinu')
        ->assertSee('DROGUERÍA SINÚ FICTICIA')
        ->assertDontSee($second->provider->name);
});

it('muestra las columnas sensibles a quien verifica y al oficial de cumplimiento', function (): void {
    reportProvider(ProviderScope::Administrative, ['monthly_income' => 12345678]);

    Livewire::actingAs(userWith(['administrative-providers-read', 'administrative-providers-process']))
        ->test('administrative::pages.administrative-provider-report')
        ->assertSee('Ingresos mensuales')->assertSee('$ 12.345.678');

    $officer = userWith('administrative-providers-read');
    setComplianceOfficer($officer->id);

    Livewire::actingAs($officer)->test('administrative::pages.administrative-provider-report')->assertSee('$ 12.345.678');
});

it('exige el permiso de lectura del proceso', function (): void {
    $this->actingAs(userWith('administrative-providers-read'))->get(route('commercial-providers.report'))->assertForbidden();
    $this->actingAs(userWith('administrative-providers-read'))->get(route('administrative-providers.report'))->assertOk();
});

it('exporta lo filtrado con las hojas de contactos y accionistas', function (): void {
    Excel::fake();
    reportProvider(ProviderScope::Administrative);

    Livewire::actingAs(userWith('administrative-providers-read'))
        ->test('administrative::pages.administrative-provider-report')
        ->call('export');

    Excel::assertDownloaded('proveedores-administrative-informacion-'.now()->format('Y-m-d_His').'.xlsx',
        fn ($export): bool => count($export->sheets()) === 3 && $export->sheets()[1]->array() !== []);
});

it('genera el Excel real con el accionista, sin objetos en las celdas', function (): void {
    reportProvider(ProviderScope::Administrative);
    $officer = userWith(['administrative-providers-read', 'administrative-providers-process']);

    $response = Livewire::actingAs($officer)
        ->test('administrative::pages.administrative-provider-report')
        ->call('export');

    $response->assertFileDownloaded();
    $path = tempnam(sys_get_temp_dir(), 'report');
    file_put_contents($path, base64_decode($response->effects['download']['content']));
    $sheet = IOFactory::load($path)->getSheetByName('Accionistas');
    unlink($path);

    expect($sheet->getCell('C3')->getValue())->toBe('CC')
        ->and($sheet->getCell('E3')->getValue())->toBe('Socia Ficticia');
});

it('lista en el reporte PEP al proveedor PEP, al PEP relacionado y a los familiares PEP', function (): void {
    reportProvider(ProviderScope::Administrative, ['declares_pep' => true, 'public_office' => 'Concejal', 'is_pep' => true, 'risk_level' => RiskLevel::High]);
    reportProvider(ProviderScope::Commercial, ['has_pep_relationship' => true, 'pep_relation_name' => 'Pedro Relacionado', 'pep_relation_identification' => '99887766',
        'pep_relation_office' => 'Gobernador', 'pep_relation_relationship' => 'Socio']);
    $natural = ProviderVersion::factory()->approved()->for(Provider::factory()->natural())->create();
    $natural->pepRelatives()->create(['document_type' => 'CC', 'identification' => '11223344', 'name' => 'Familiar Ficticio', 'relationship' => 'Hermano',
        'is_pep' => true, 'public_office' => 'Alcalde']);
    $natural->pepRelatives()->create(['document_type' => 'CC', 'identification' => '44332211', 'name' => 'Familiar No PEP', 'relationship' => 'Primo', 'is_pep' => false]);
    ProviderLinkage::factory()->scope(ProviderScope::Commercial)->active()->create(['provider_id' => $natural->provider_id]);
    reportProvider(ProviderScope::Commercial);

    $officer = userWith();
    setComplianceOfficer($officer->id);

    Livewire::actingAs($officer)->test('pages::provider-pep-report')
        ->assertOk()
        ->assertSee('Ana Ficticia Pérez')->assertSee('Concejal')
        ->assertSee('Pedro Relacionado')->assertSee('Gobernador')
        ->assertSee('Familiar Ficticio')
        ->assertDontSee('Familiar No PEP')
        ->assertSet('typeCounts', ['Proveedor PEP' => 1, 'Relacionado con PEP' => 1, 'Familiar PEP' => 1]);
});

it('limita el reporte PEP a los procesos donde el usuario ve datos sensibles', function (): void {
    reportProvider(ProviderScope::Administrative, ['declares_pep' => true, 'public_office' => 'Concejal', 'legal_representative_name' => 'Representante Administrativo']);
    reportProvider(ProviderScope::Commercial, ['declares_pep' => true, 'public_office' => 'Edil', 'legal_representative_name' => 'Representante Comercial']);

    Livewire::actingAs(userWith(['commercial-providers-read', 'commercial-providers-process']))
        ->test('pages::provider-pep-report')
        ->assertSee('Representante Comercial')
        ->assertDontSee('Representante Administrativo');

    $this->actingAs(userWith(['administrative-providers-read', 'commercial-providers-read']))
        ->get(route('provider-reports.pep'))->assertForbidden();
});
