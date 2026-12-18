<?php

use App\Actions\Providers\ProviderFormInvitations;
use App\Actions\Providers\ProviderWorkflow;
use App\Enums\ProviderInvitationStatus;
use App\Enums\ProviderRequestType;
use App\Enums\ProviderScope;
use App\Enums\ProviderVersionStatus;
use App\Enums\SignatureStep;
use App\Mail\ProviderFormInvitationMail;
use App\Mail\ProviderPortalCodeMail;
use App\Models\EconomicActivity;
use App\Models\GeographicLocation;
use App\Models\ProviderFormInvitation;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use App\Models\ProviderVersionDocument;
use App\Models\User;
use App\Notifications\SystemNotice;
use App\Settings\CompanySettings;
use Database\Seeders\CharacteristicOptionSeeder;
use Database\Seeders\ProcessSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * Enlace del proveedor para actualizar y firmar el FO-300-01 sin usuario (decisiones del 2026-12-11).
 */
beforeEach(function (): void {
    $this->seed([ProcessSeeder::class, CharacteristicOptionSeeder::class]);
    Mail::fake();
    Notification::fake();
    Storage::fake('local');
});

/** Proveedor jurídico con FO-300-01 vigente del año anterior, completo, y su vinculación comercial activa. */
function portalProvider(): ProviderLinkage
{
    $colombia = GeographicLocation::factory()->create(['code' => 'CO', 'name' => 'Colombia']);
    $department = GeographicLocation::factory()->department($colombia)->create(['code' => '23', 'name' => 'Córdoba']);
    $city = GeographicLocation::factory()->city($department)->create(['code' => '23001', 'name' => 'Montería']);
    $activity = EconomicActivity::create(['code' => '4645', 'description' => 'Comercio al por mayor de productos farmacéuticos']);

    test()->travelTo(now()->subYear());
    $version = ProviderVersion::factory()->approved()->create([
        'country_id' => $colombia->id, 'department_id' => $department->id, 'municipality_id' => $city->id,
        'economic_activity_id' => $activity->id, 'economic_activity_description' => $activity->description,
        'tax_regime' => 'Responsable de IVA', 'company_type' => 'Unión temporal',
        'legal_representative_name' => 'Ana Ficticia Pérez', 'legal_representative_document_type' => 'CC', 'legal_representative_identification' => '10203040',
    ]);
    test()->travelBack();

    return ProviderLinkage::factory()->scope(ProviderScope::Commercial)->active()->create(['provider_id' => $version->provider_id]);
}

/** Envía el enlace y devuelve [enlace, token] (el token sale de la URL del correo). */
function portalInvite(ProviderLinkage $linkage, User $actor): array
{
    $invitation = app(ProviderFormInvitations::class)->invite($linkage, 'ventas@proveedor-ficticio.com', $actor);
    $url = null;
    Mail::assertSent(ProviderFormInvitationMail::class, function (ProviderFormInvitationMail $mail) use (&$url): bool {
        $url = $mail->url();

        return true;
    });

    return [$invitation, basename((string) parse_url((string) $url, PHP_URL_PATH))];
}

/** Último código enviado al proveedor (viaja en el asunto del correo). */
function portalLastCode(): string
{
    $code = '';
    Mail::assertSent(ProviderPortalCodeMail::class, function (ProviderPortalCodeMail $mail) use (&$code): bool {
        preg_match('/(\d{6})/', $mail->envelope()->subject, $match);
        $code = $match[1];

        return true;
    });

    return $code;
}

/** Abre la página pública con el token y confirma la identidad con el código. */
function portalVerified(string $token): Testable
{
    $page = Livewire::test('pages::provider-portal', ['token' => $token])->call('requestCode');

    return $page->set('code', portalLastCode())->call('confirmCode')->assertHasNoErrors();
}

it('envía el enlace: abre la actualización anual y un reenvío anula el anterior', function (): void {
    $linkage = portalProvider();
    $actor = userWith(['commercial-providers-read', 'commercial-providers-create', 'commercial-providers-update']);

    expect($actor->can('inviteProvider', $linkage))->toBeTrue()
        ->and(userWith(['commercial-providers-create'])->can('inviteProvider', $linkage))->toBeFalse();

    [$first] = portalInvite($linkage, $actor);
    $draft = $linkage->provider->openVersion()->first();

    expect($draft->request_type)->toBe(ProviderRequestType::Update)
        ->and($draft->status)->toBe(ProviderVersionStatus::Draft)
        ->and($first->email)->toBe('ventas@proveedor-ficticio.com')
        ->and($first->token_hash)->toHaveLength(64)
        ->and($first->expires_at->isSameDay(now()->addDays(ProviderFormInvitation::VALIDITY_DAYS)))->toBeTrue();

    // Sigue permitido mientras la actualización esté en Borrador: el reenvío anula el enlace anterior.
    expect($actor->can('inviteProvider', $linkage->fresh()))->toBeTrue();
    app(ProviderFormInvitations::class)->invite($linkage->fresh(), 'otro@proveedor-ficticio.com', $actor);

    expect($first->fresh()->status())->toBe(ProviderInvitationStatus::Revoked)
        ->and($draft->invitations()->count())->toBe(2);
});

it('envía el enlace a un proveedor básico cuyo último FO-300-01 es histórico; no si ya tiene el de este año', function (): void {
    // Como los cargados del sistema anterior: formato aprobado de 2024 que no quedó vigente (proveedor básico).
    $linkage = portalProvider();
    $linkage->provider->versions()->update(['created_at' => now()->subYears(2)]);
    $linkage->provider->update(['current_version_id' => null, 'next_update_on' => null]);
    $actor = userWith(['commercial-providers-read', 'commercial-providers-create', 'commercial-providers-update']);

    expect($linkage->fresh()->provider->hasApprovedForm())->toBeTrue()
        ->and($actor->can('inviteProvider', $linkage->fresh()))->toBeTrue();

    portalInvite($linkage->fresh(), $actor);
    $draft = $linkage->provider->openVersion()->first();

    expect($draft->request_type)->toBe(ProviderRequestType::Update)
        ->and($draft->legal_representative_name)->toBe('Ana Ficticia Pérez')
        ->and($draft->monthly_income)->toBeNull();

    // Con el FO-300-01 de este año ya enviado a revisión, el botón no aparece (regla anual).
    $draft->update(['status' => ProviderVersionStatus::Verification]);
    expect($actor->can('inviteProvider', $linkage->fresh()))->toBeFalse();
});

it('envía el enlace del primer FO-300-01 a un proveedor sin formato aprobado solo si Datos de la empresa lo permite', function (): void {
    $actor = userWith(['commercial-providers-create', 'commercial-providers-update']);
    $basic = ProviderLinkage::factory()->scope(ProviderScope::Commercial)->active()->create();
    $settings = app(CompanySettings::class);

    // Apagado: el enlace solo sirve para actualizar un formato aprobado.
    $settings->fill(['provider_invitation_without_approved_form' => false])->save();

    expect($actor->can('inviteProvider', $basic))->toBeFalse()
        ->and(fn () => app(ProviderFormInvitations::class)->invite($basic, 'a@b.com', $actor))
        ->toThrow(ValidationException::class);

    // Encendido (defecto): abre su primer formato (Vinculación) con los datos básicos y le envía el enlace.
    $settings->fill(['provider_invitation_without_approved_form' => true])->save();

    expect($actor->can('inviteProvider', $basic->fresh()))->toBeTrue();
    app(ProviderFormInvitations::class)->invite($basic->fresh(), 'nuevo@proveedor-ficticio.com', $actor);

    $draft = $basic->provider->openVersion()->first();
    expect($draft->request_type)->toBe(ProviderRequestType::Linkage)
        ->and($draft->status)->toBe(ProviderVersionStatus::Draft);
    Mail::assertSent(ProviderFormInvitationMail::class, fn (ProviderFormInvitationMail $mail): bool => $mail->isLinkage()
        && str_starts_with($mail->envelope()->subject ?? '', 'Vinculación como proveedor'));
});

it('no envía el enlace con el segmento comercial vacío', function (): void {
    $actor = userWith(['commercial-providers-create', 'commercial-providers-update']);
    $linkage = portalProvider();
    $linkage->update(['commercial_segment' => null]);

    expect(fn () => app(ProviderFormInvitations::class)->invite($linkage->fresh(), 'a@b.com', $actor))
        ->toThrow(ValidationException::class, 'segmento comercial');
});

it('la página pública exige el código antes de mostrar los datos del proveedor', function (): void {
    $linkage = portalProvider();
    [, $token] = portalInvite($linkage, userWith(['commercial-providers-create', 'commercial-providers-update']));

    Livewire::test('pages::provider-portal', ['token' => str_repeat('x', 64)])->assertSee('Enlace no válido');

    $page = Livewire::test('pages::provider-portal', ['token' => $token])
        ->assertSee('Enviarme el código')
        ->assertDontSee('Ana Ficticia Pérez');

    // Sin confirmar el código no se puede guardar.
    $page->call('save')->assertForbidden();

    $page = Livewire::test('pages::provider-portal', ['token' => $token])->call('requestCode');
    $code = portalLastCode();
    $wrong = $code === '000000' ? '111111' : '000000';

    $page->set('code', $wrong)->call('confirmCode')->assertHasErrors('code')->assertDontSee('Ana Ficticia Pérez');
    $page->set('code', $code)->call('confirmCode')->assertHasNoErrors()->assertSee('Firmar y enviar')
        ->assertSet('form.legal_representative_name', 'Ana Ficticia Pérez');

    // El código se consume: no sirve dos veces.
    expect(ProviderFormInvitation::first()->code_hash)->toBeNull()
        ->and(ProviderFormInvitation::first()->opened_at)->not->toBeNull();
});

it('agota el código tras cinco intentos fallidos', function (): void {
    [$invitation, $token] = portalInvite(portalProvider(), userWith(['commercial-providers-create', 'commercial-providers-update']));
    $page = Livewire::test('pages::provider-portal', ['token' => $token])->call('requestCode');
    $wrong = portalLastCode() === '000000' ? '111111' : '000000';

    foreach (range(1, ProviderFormInvitation::CODE_ATTEMPTS) as $attempt) {
        $page->set('code', $wrong)->call('confirmCode');
    }

    $page->assertHasErrors(['code']);
    expect($invitation->fresh()->code_hash)->toBeNull();
});

it('el proveedor guarda, carga anexos y firma con los datos del representante legal; la versión sigue en Borrador', function (): void {
    $linkage = portalProvider();
    $sender = userWith(['commercial-providers-read', 'commercial-providers-create', 'commercial-providers-update']);
    [$invitation, $token] = portalInvite($linkage, $sender);
    $page = portalVerified($token);

    // Sin la información financiera del año no se firma (la actualización nace sin cifras).
    $page->call('startSigning')->assertSet('showSignature', false);

    $page->set('form.phone', '3009998877')
        ->set('form.monthly_income', '45000000')
        ->set('form.total_assets', '900000000')->set('form.total_liabilities', '300000000')->set('form.total_equity', '600000000')
        ->call('save')->assertHasNoErrors();

    $version = $invitation->version->fresh();
    expect($version->phone)->toBe('3009998877');

    // Anexo cargado por el proveedor: sin usuario.
    $page->set('documentForm.type', ProviderVersionDocument::RUT_TYPE)
        ->set('documentForm.issued_on', now()->toDateString())
        ->set('documentForm.file', UploadedFile::fake()->create('rut.pdf', 50, 'application/pdf'))
        ->call('addDocument')->assertHasNoErrors();
    expect($version->documents()->first()->uploaded_by)->toBeNull();

    $page->call('startSigning')->assertSet('showSignature', true)
        ->set('signatureCode', portalLastCode())
        ->call('confirmSignature')->assertHasNoErrors()->assertSet('signed', true)->assertSee('Gracias');

    $signature = $version->fresh()->signatureFor(SignatureStep::ProviderSignature);
    expect($signature->user_id)->toBeNull()
        ->and($signature->signer_name)->toBe('Ana Ficticia Pérez')
        ->and($signature->signer_identification)->toBe('10203040')
        ->and($signature->signer_position)->toBe('Representante legal')
        ->and($version->fresh()->status)->toBe(ProviderVersionStatus::Draft)
        ->and($invitation->fresh()->status())->toBe(ProviderInvitationStatus::Completed);

    Notification::assertSentTo($sender, SystemNotice::class);

    // El enlace ya no sirve.
    Livewire::test('pages::provider-portal', ['token' => $token])->assertSee('Este formato ya fue firmado');

    // El detalle interno muestra el estado y la firma del proveedor.
    Livewire::actingAs($sender)->test('shopping::pages.commercial-provider-show', ['linkage' => $linkage])
        ->assertSee('Diligenciado y firmado por el proveedor')
        ->assertSee('Firma del proveedor');
});

it('la firma del proveedor se conserva al devolver a Borrador; las internas se anulan', function (): void {
    $linkage = portalProvider();
    $actor = actingAsAdmin();
    [$invitation, $token] = portalInvite($linkage, $actor);
    $version = $invitation->version;
    $version->update(['monthly_income' => 1000000, 'total_assets' => 3, 'total_liabilities' => 1, 'total_equity' => 2]);

    app(ProviderFormInvitations::class)->sendCode($invitation);
    app(ProviderFormInvitations::class)->sign($invitation, portalLastCode());

    $workflow = app(ProviderWorkflow::class);
    $workflow->submit($version->fresh(), $actor);
    $workflow->returnToDraft($version->fresh());

    $version = $version->fresh()->load('signatures');
    expect($version->signatureFor(SignatureStep::ProviderSignature))->not->toBeNull()
        ->and($version->signatureFor(SignatureStep::Submit))->toBeNull();
});

it('el enlace vencido o anulado no deja entrar', function (): void {
    $linkage = portalProvider();
    [$invitation, $token] = portalInvite($linkage, userWith(['commercial-providers-create', 'commercial-providers-update']));

    app(ProviderFormInvitations::class)->revoke($invitation);
    Livewire::test('pages::provider-portal', ['token' => $token])->assertSee('Este enlace ya no está disponible');

    $invitation->update(['revoked_at' => null, 'expires_at' => now()->subMinute()]);
    Livewire::test('pages::provider-portal', ['token' => $token])->assertSee('Este enlace ya no está disponible')
        ->call('requestCode')->assertHasErrors('code');
});
