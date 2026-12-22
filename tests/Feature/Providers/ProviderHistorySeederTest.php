<?php

use App\Enums\IdentityDocumentType;
use App\Enums\PersonType;
use App\Enums\ProviderContactRole;
use App\Enums\ProviderFormStatus;
use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Enums\ProviderVersionStatus;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use Database\Seeders\ProviderHistorySeeder;
use Database\Seeders\ReferenceCatalogSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(ReferenceCatalogSeeder::class);
});

it('carga los formatos 2024 y 2025 como histórico sin volver vigente el formato', function (): void {
    // Proveedor básico que ya existía (sistema de requisiciones): conserva sus datos básicos.
    $existing = Provider::factory()->create([
        'identification' => '901419883', 'name' => 'GRUPO DORISA', 'document_type' => IdentityDocumentType::Nit,
        'person_type' => PersonType::Legal, 'email' => 'anterior@doriautos.test', 'current_version_id' => null, 'risk_level' => null, 'next_update_on' => null,
    ]);
    ProviderLinkage::factory()->scope(ProviderScope::Administrative)->active()->create(['provider_id' => $existing->id]);

    $this->seed(ProviderHistorySeeder::class);

    $existing->refresh()->load('openVersion');
    $versions = $existing->versions()->with('contacts')->orderBy('number')->get();

    expect($versions->map(fn (ProviderVersion $version) => $version->created_at->year)->all())->toBe([2024, 2025])
        ->and($versions->every(fn (ProviderVersion $version) => $version->status === ProviderVersionStatus::Approved))->toBeTrue()
        ->and($existing->email)->toBe('anterior@doriautos.test')
        ->and($existing->formStatus())->toBe(ProviderFormStatus::None);

    // Sin valores reales en la prueba (el repositorio es público): se comprueba que el formato traiga los datos.
    $latest = $versions->last();
    expect($latest->legal_representative_name)->not->toBeEmpty()
        ->and($latest->legal_representative_identification)->toMatch('/^\\d+$/')
        ->and($latest->email)->toContain('@')
        ->and($latest->contacts->firstWhere('role', ProviderContactRole::SalesRepresentative)?->email)->toContain('@');

    // Proveedores que no existían: se crean básicos con vinculación administrativa (Activa o Inactiva según el
    // estado del archivo); los de persona natural sin representante legal.
    $created = Provider::query()->where('person_type', PersonType::Natural)->with(['linkages', 'versions'])->get();

    expect($created)->not->toBeEmpty()
        ->and($created->every(fn (Provider $provider) => $provider->current_version_id === null))->toBeTrue()
        ->and($created->every(fn (Provider $provider) => $provider->linkages->first()?->scope === ProviderScope::Administrative))->toBeTrue()
        ->and($created->contains(fn (Provider $provider) => $provider->linkages->first()?->status === ProviderLinkageStatus::Active))->toBeTrue()
        ->and($created->flatMap->versions->every(fn (ProviderVersion $version) => $version->legal_representative_name === null))->toBeTrue();
});

it('no duplica los años ya cargados al ejecutarse de nuevo', function (): void {
    $this->seed(ProviderHistorySeeder::class);
    $versions = ProviderVersion::count();
    $providers = Provider::count();

    $this->seed(ProviderHistorySeeder::class);

    expect(ProviderVersion::count())->toBe($versions)
        ->and(Provider::count())->toBe($providers)
        ->and($versions)->toBeGreaterThan(100);
});

it('muestra de entrada el último año cargado de un proveedor básico', function (): void {
    $this->seed(ProviderHistorySeeder::class);
    $provider = Provider::with(['linkages', 'versions'])->where('identification', '900808189')->firstOrFail();

    Livewire::actingAs(actingAsAdmin())
        ->test('administrative::pages.administrative-provider-show', ['linkage' => $provider->linkages->first()])
        ->assertSet('selectedVersionId', $provider->versions->sortByDesc('number')->first()->id)
        ->assertSee('Años del FO-300-01')
        ->assertSee('no está vigente')
        ->assertSee('Sin registro en el sistema (formato físico)');

    Livewire::actingAs(actingAsAdmin())
        ->test('administrative::pages.administrative-provider-index')
        ->set('filterIdentification', '900808189')
        ->assertSee('Último 2025');
});
