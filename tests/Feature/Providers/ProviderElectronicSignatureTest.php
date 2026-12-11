<?php

use App\Actions\Providers\ProviderWorkflow;
use App\Enums\ProviderScope;
use App\Enums\ProviderVersionStatus;
use App\Enums\SignatureStep;
use App\Models\ElectronicSignature;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use App\Settings\CompanySettings;
use App\Support\ProviderVersionPdf;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

/** Proveedor comercial con su versión en el estado indicado. */
function signatureProvider(ProviderVersionStatus $status): ProviderLinkage
{
    $version = ProviderVersion::factory()->status($status)->create();

    return ProviderLinkage::factory()->scope(ProviderScope::Commercial)->create(['provider_id' => $version->provider_id]);
}

it('firma con la contraseña en un modal y deja la evidencia con su código', function (): void {
    $linkage = signatureProvider(ProviderVersionStatus::Verification);
    $verifier = userWith(['commercial-providers-read', 'commercial-providers-process']);

    Livewire::actingAs($verifier)
        ->test('shopping::pages.commercial-provider-show', ['linkage' => $linkage])
        ->set('restrictiveListsCheckedOn', now()->toDateString())
        ->call('startVerification')
        ->assertSet('showSignature', true)
        ->assertSee('Firmar electrónicamente')
        ->set('signaturePassword', 'password')
        ->call('confirmSignature')
        ->assertHasNoErrors()
        ->assertSet('showSignature', false)
        ->assertSet('signaturePassword', '');

    $version = $linkage->provider->versions()->first();
    $signature = $version->signatures()->first();

    expect($version->status)->toBe(ProviderVersionStatus::Approval)
        ->and($signature->step)->toBe(SignatureStep::Verify)
        ->and($signature->signer_name)->toBe($verifier->fullName())
        ->and($signature->signer_identification)->toBe((string) $verifier->identification)
        ->and($signature->verification_code)->toMatch('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/')
        ->and($signature->matchesDocument())->toBeTrue();
});

it('no firma con una contraseña incorrecta y bloquea tras cinco intentos', function (): void {
    $linkage = signatureProvider(ProviderVersionStatus::Verification);
    $verifier = userWith(['commercial-providers-read', 'commercial-providers-process']);
    RateLimiter::clear('electronic-signature:'.$verifier->id);

    $component = Livewire::actingAs($verifier)->test('shopping::pages.commercial-provider-show', ['linkage' => $linkage]);

    foreach (range(1, 5) as $attempt) {
        $component->sign('verify', 'incorrecta')->assertHasErrors(['signaturePassword']);
    }

    // Con el límite alcanzado, ni la contraseña correcta firma.
    $component->set('restrictiveListsCheckedOn', now()->toDateString())->sign('verify')->assertHasErrors(['signaturePassword']);

    expect($linkage->provider->versions()->first()->status)->toBe(ProviderVersionStatus::Verification)
        ->and(ElectronicSignature::count())->toBe(0);
});

it('rechaza las acciones de firma llamadas sin pasar por la contraseña', function (): void {
    $linkage = signatureProvider(ProviderVersionStatus::Verification);

    Livewire::actingAs(userWith(['commercial-providers-read', 'commercial-providers-process']))
        ->test('shopping::pages.commercial-provider-show', ['linkage' => $linkage])
        ->call('verify')
        ->assertForbidden();

    // Solo se abren en el modal las acciones que se firman.
    Livewire::actingAs(userWith('commercial-providers-read'))
        ->test('shopping::pages.commercial-provider-show', ['linkage' => $linkage])
        ->call('openSignature', 'reject')
        ->assertNotFound();
});

it('anula las firmas al devolver a Borrador y detecta cambios posteriores del documento', function (): void {
    $linkage = signatureProvider(ProviderVersionStatus::Verification);
    $version = $linkage->provider->versions()->first();
    $workflow = app(ProviderWorkflow::class);

    $workflow->verify($version, actingAsAdmin(), null, now()->toDateString());
    $signature = ElectronicSignature::firstOrFail();

    // Un cambio en el contenido firmado rompe la correspondencia de la firma.
    ProviderVersion::whereKey($version->id)->update(['phone' => '3009999999']);
    expect($signature->fresh()->matchesDocument())->toBeFalse();

    $workflow->returnToDraft($version->fresh());
    expect($signature->fresh()->isVoided())->toBeTrue();
});

it('imprime el sello de la firma en el PDF y la consulta por código', function (): void {
    $linkage = signatureProvider(ProviderVersionStatus::Verification);
    $version = $linkage->provider->versions()->first();
    $admin = actingAsAdmin();
    app(ProviderWorkflow::class)->verify($version, $admin, null, now()->toDateString());
    $code = ElectronicSignature::value('verification_code');

    $html = view('pdf.provider-version', [
        'version' => $version->fresh()->load(ProviderVersionPdf::RELATIONS), 'company' => app(CompanySettings::class), 'logo' => null, 'sensitive' => true,
    ])->render();

    // El nombre va escapado en el HTML (un apellido como O'Connell sale con &#039;).
    expect($html)->toContain('Firmado electrónicamente por:', e($admin->fullName()), $code);

    Livewire::actingAs(userWith())
        ->test('pages::signature-verify')
        ->set('code', strtolower(str_replace('-', '', $code)))
        ->call('verify')
        ->assertSee('Firma válida')
        ->assertSee($admin->fullName())
        ->set('code', 'ZZZZ-ZZZZ')
        ->call('verify')
        ->assertSee('No existe una firma');
});
