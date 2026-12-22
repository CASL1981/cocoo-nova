<?php

use App\Actions\Signatures\RecordElectronicSignature;
use App\Enums\SignatureStep;
use App\Enums\UserStatus;
use App\Models\EconomicActivity;
use App\Models\GeographicLocation;
use App\Models\Role;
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
use Modules\Sales\App\Actions\CustomerFormInvitations;
use Modules\Sales\App\Actions\CustomerWorkflow;
use Modules\Sales\App\Enums\CustomerContactRole;
use Modules\Sales\App\Enums\CustomerInvitationStatus;
use Modules\Sales\App\Enums\CustomerRequestType;
use Modules\Sales\App\Enums\CustomerStatus;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\App\Mail\CustomerFormInvitationMail;
use Modules\Sales\App\Mail\CustomerPortalCodeMail;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerContact;
use Modules\Sales\App\Models\CustomerFormInvitation;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * Ventas → Clientes (fase 3): enlace para que el cliente diligencie y firme su formato sin usuario. Decisiones del
 * 2026-12-22: la versión queda en Borrador tras la firma, interruptor para clientes sin formato aprobado, envío uno
 * por uno y masivo, y el cliente carga anexos. Datos ficticios.
 */
beforeEach(function (): void {
    $this->seed([ProcessSeeder::class, CharacteristicOptionSeeder::class]);
    Mail::fake();
    Notification::fake();
    Storage::fake('local');
});

/** Cliente activo con formato aprobado del año anterior (completo) y contacto de facturación. */
function portalCustomer(): Customer
{
    $colombia = GeographicLocation::query()->firstWhere('code', 'CO') ?? GeographicLocation::factory()->create(['code' => 'CO', 'name' => 'Colombia']);
    $department = GeographicLocation::query()->firstWhere('code', '23') ?? GeographicLocation::factory()->department($colombia)->create(['code' => '23', 'name' => 'Córdoba']);
    $city = GeographicLocation::query()->firstWhere('code', '23001') ?? GeographicLocation::factory()->city($department)->create(['code' => '23001', 'name' => 'Montería']);
    $activity = EconomicActivity::query()->firstWhere('code', '4773') ?? EconomicActivity::create(['code' => '4773', 'description' => 'Comercio al por menor de productos farmacéuticos']);

    test()->travelTo(now()->subYear());
    $customer = Customer::factory()->active()->create(['email' => 'general@cliente-ficticio.com']);
    $version = CustomerVersion::factory()->create([
        'customer_id' => $customer->id,
        'status' => CustomerVersionStatus::Approved,
        'country_id' => $colombia->id, 'department_id' => $department->id, 'municipality_id' => $city->id,
        'economic_activity_id' => $activity->id, 'economic_activity_description' => $activity->description,
        'tax_regime' => 'Responsable de IVA', 'company_type' => 'Unión temporal',
        'total_assets' => '100000000', 'total_liabilities' => '20000000', 'total_equity' => '80000000',
        'accepts_truthfulness' => true, 'accepts_data_processing' => true, 'accepts_information_received' => true, 'accepts_funds_origin' => true,
        'legal_representative_name' => 'Laura Ficticia Gómez', 'legal_representative_document_type' => 'CC', 'legal_representative_identification' => '10203040',
    ]);
    CustomerContact::create([
        'customer_version_id' => $version->id, 'role' => CustomerContactRole::Billing,
        'name' => 'Facturación Ficticia', 'job_title' => 'Contadora', 'phone' => '3000000000', 'email' => 'facturas@cliente-ficticio.com',
    ]);
    $customer->update(['current_version_id' => $version->id, 'next_update_on' => now()->addYear()]);
    test()->travelBack();

    return $customer->refresh();
}

function portalCustomerManager(): User
{
    return userWith(['customers-read', 'customers-create', 'customers-update']);
}

/** Envía el enlace y devuelve [enlace, token] (el token sale de la URL del correo). */
function customerPortalInvite(Customer $customer, User $actor, ?string $email = null): array
{
    $invitation = app(CustomerFormInvitations::class)->invite($customer, $email ?? $customer->preferredContactEmail(), $actor);
    $url = null;
    Mail::assertSent(CustomerFormInvitationMail::class, function (CustomerFormInvitationMail $mail) use (&$url): bool {
        $url = $mail->url();

        return true;
    });

    return [$invitation, basename((string) parse_url((string) $url, PHP_URL_PATH))];
}

/** Último código enviado al cliente (viaja en el asunto del correo). */
function customerPortalLastCode(): string
{
    $code = '';
    Mail::assertSent(CustomerPortalCodeMail::class, function (CustomerPortalCodeMail $mail) use (&$code): bool {
        preg_match('/(\d{6})/', $mail->envelope()->subject, $match);
        $code = $match[1];

        return true;
    });

    return $code;
}

/** Abre la página pública con el token y confirma la identidad con el código. */
function customerPortalVerified(string $token): Testable
{
    $page = Livewire::test('sales::pages.customer-portal', ['token' => $token])->call('requestCode');

    return $page->set('code', customerPortalLastCode())->call('confirmCode')->assertHasNoErrors();
}

it('envía el enlace al correo de facturación: abre la actualización anual y un reenvío anula el anterior', function (): void {
    $customer = portalCustomer();
    $actor = portalCustomerManager();

    expect($customer->preferredContactEmail())->toBe('facturas@cliente-ficticio.com')
        ->and($actor->can('inviteCustomer', $customer))->toBeTrue()
        ->and(userWith(['customers-read', 'customers-update'])->can('inviteCustomer', $customer))->toBeFalse();

    [$first] = customerPortalInvite($customer, $actor);
    $draft = $customer->openVersion()->firstOrFail();

    expect($draft->request_type)->toBe(CustomerRequestType::Update)
        ->and($draft->status)->toBe(CustomerVersionStatus::Draft)
        ->and($first->email)->toBe('facturas@cliente-ficticio.com')
        ->and($first->token_hash)->toHaveLength(64)
        ->and($first->expires_at->isSameDay(now()->addDays(CustomerFormInvitation::VALIDITY_DAYS)))->toBeTrue();

    expect($actor->can('inviteCustomer', $customer->fresh()))->toBeTrue();
    app(CustomerFormInvitations::class)->invite($customer->fresh(), 'otro@cliente-ficticio.com', $actor);

    expect($first->fresh()->status())->toBe(CustomerInvitationStatus::Revoked)
        ->and($draft->invitations()->count())->toBe(2);
});

it('respeta el interruptor de clientes sin formato aprobado y no envía a inactivos', function (): void {
    $actor = portalCustomerManager();
    $basic = Customer::factory()->create(['email' => 'nuevo@cliente-ficticio.com']);

    expect($basic->canReceiveFormLink())->toBeTrue();
    [$invitation] = customerPortalInvite($basic, $actor);
    expect($invitation->version->request_type)->toBe(CustomerRequestType::Linkage);

    $settings = app(CompanySettings::class);
    $settings->customer_invitation_without_approved_form = false;
    $settings->save();

    $other = Customer::factory()->create();
    expect($other->canReceiveFormLink())->toBeFalse()
        ->and($actor->can('inviteCustomer', $other))->toBeFalse()
        ->and(fn () => app(CustomerFormInvitations::class)->invite($other, 'x@cliente-ficticio.com', $actor))->toThrow(ValidationException::class);

    $inactive = portalCustomer();
    $inactive->update(['status' => CustomerStatus::Inactive]);
    expect($actor->can('inviteCustomer', $inactive))->toBeFalse()
        ->and(fn () => app(CustomerFormInvitations::class)->invite($inactive, 'x@cliente-ficticio.com', $actor))->toThrow(ValidationException::class);
});

it('envía enlaces masivos desde el listado e informa los omitidos', function (): void {
    $actor = portalCustomerManager();
    $ok = portalCustomer();
    $inactive = portalCustomer();
    $inactive->update(['status' => CustomerStatus::Inactive]);

    Livewire::actingAs($actor)->test('sales::pages.customer-index')
        ->set('selected', [(string) $ok->id, (string) $inactive->id])
        ->call('sendInvitations')
        ->assertSet('selected', [])
        ->assertSet('invitationSkipped', [$inactive->name.': El cliente está inactivo: actívalo antes de enviarle el enlace.']);

    Mail::assertSent(CustomerFormInvitationMail::class, 1);
    expect($ok->openVersion()->firstOrFail()->invitations()->count())->toBe(1);

    Livewire::actingAs(userWith(['customers-read', 'customers-update']))->test('sales::pages.customer-index')
        ->set('selected', [(string) $ok->id])->call('sendInvitations')->assertForbidden();
});

it('exige el token en la sesión y el código: sin ellos no se pide código ni se edita', function (): void {
    [, $token] = customerPortalInvite(portalCustomer(), portalCustomerManager());

    Livewire::test('sales::pages.customer-portal', ['token' => str_repeat('a', 64)])->assertSee('Enlace no válido');

    Livewire::test('sales::pages.customer-portal', ['token' => $token])->assertSee('Enviarme el código')
        ->call('save')->assertForbidden();

    Livewire::test('sales::pages.customer-portal', ['token' => $token])->call('addRelative')->assertForbidden();
    Livewire::test('sales::pages.customer-portal', ['token' => $token])->call('downloadDocument', 1)->assertForbidden();
});

it('limita los intentos del código y los códigos por hora', function (): void {
    [$invitation, $token] = customerPortalInvite(portalCustomer(), portalCustomerManager());
    $page = Livewire::test('sales::pages.customer-portal', ['token' => $token])->call('requestCode');

    foreach (range(1, CustomerFormInvitation::CODE_ATTEMPTS) as $ignored) {
        $page->set('code', '000000')->call('confirmCode')->assertHasErrors('code');
    }
    expect($invitation->fresh()->code_hash)->toBeNull();

    $page->call('requestCode')->call('requestCode')->call('requestCode')->assertHasErrors('code');
    Mail::assertSent(CustomerPortalCodeMail::class, CustomerFormInvitation::CODES_PER_HOUR);
});

it('el cliente diligencia, carga anexos y firma: la versión queda en Borrador y se avisa a quien envió', function (): void {
    $customer = portalCustomer();
    $actor = portalCustomerManager();
    $admin = User::factory()->create();
    $admin->assignRole(Role::firstOrCreate(['name' => Role::ADMINISTRATOR, 'guard_name' => 'web']));
    [$invitation, $token] = customerPortalInvite($customer, $actor);
    $priceList = $customer->price_list;

    $page = customerPortalVerified($token)
        ->set('form.phone', '3109998877')
        ->set('form.total_assets', '120000000')->set('form.total_liabilities', '30000000')->set('form.total_equity', '90000000')
        ->set('form.monthly_income', '8000000')
        ->set('form.identification', '999999999')
        ->call('save')->assertHasNoErrors();

    $version = $invitation->version->refresh();
    expect($version->phone)->toBe('3109998877')
        ->and($version->identification)->toBe($customer->identification)
        ->and($customer->refresh()->price_list)->toBe($priceList)
        ->and($invitation->fresh()->opened_at)->not->toBeNull();

    $page->set('documentForm.type', 'Registro único tributario (RUT)')
        ->set('documentForm.file', UploadedFile::fake()->create('rut.pdf', 50, 'application/pdf'))
        ->call('addDocument')->assertHasNoErrors();
    expect($version->documents()->first()?->uploaded_by)->toBeNull();

    $page->set('form.accepts_funds_origin', false)->call('startSigning')->assertSet('showSignature', false);
    $page->set('form.accepts_funds_origin', true)->call('startSigning')->assertSet('showSignature', true);

    $page->set('signatureCode', '000000')->call('confirmSignature')->assertHasErrors('signatureCode');
    expect($invitation->fresh()->code_attempts)->toBe(1);

    $page->set('signatureCode', customerPortalLastCode())->call('confirmSignature')->assertSet('signed', true);

    $version->refresh();
    $signature = $version->signatureFor(SignatureStep::CustomerSignature);
    expect($version->status)->toBe(CustomerVersionStatus::Draft)
        ->and($signature?->user_id)->toBeNull()
        ->and($signature?->signer_name)->toBe('Laura Ficticia Gómez')
        ->and($signature?->signer_position)->toBe('Representante legal')
        ->and($invitation->fresh()->status())->toBe(CustomerInvitationStatus::Completed);

    // Sin vendedor: avisa a los administradores y a quien envió el enlace.
    Notification::assertSentTo($actor, SystemNotice::class);
    Notification::assertSentTo($admin, SystemNotice::class);

    // El enlace firmado ya no sirve, y devolver a Borrador no anula la firma del cliente.
    Livewire::test('sales::pages.customer-portal', ['token' => $token])->assertSee('Este formato ya fue firmado');
    app(RecordElectronicSignature::class)->voidAll($version);
    expect($version->signatureFor(SignatureStep::CustomerSignature)?->voided_at)->toBeNull();
});

it('el detalle envía y anula el enlace; un formato en revisión ya no lo admite', function (): void {
    $customer = portalCustomer();
    $actor = portalCustomerManager();

    $page = Livewire::actingAs($actor)->test('sales::pages.customer-show', ['customer' => $customer->id])
        ->call('openInvitation')->assertSet('invitationEmail', 'facturas@cliente-ficticio.com')
        ->set('invitationEmail', 'no-es-correo')->call('sendInvitation')->assertHasErrors('invitationEmail')
        ->set('invitationEmail', 'compras@cliente-ficticio.com')->call('sendInvitation')->assertHasNoErrors()
        ->assertSee('compras@cliente-ficticio.com');

    $invitation = CustomerFormInvitation::query()->latest('id')->firstOrFail();
    $page->call('revokeInvitation');
    expect($invitation->fresh()->status())->toBe(CustomerInvitationStatus::Revoked);

    $invitation->version->update(['total_assets' => '100000000', 'total_liabilities' => '20000000', 'total_equity' => '80000000', 'monthly_income' => '5000000']);
    app(CustomerWorkflow::class)->submit($invitation->version->refresh(), $actor);
    expect($actor->can('inviteCustomer', $customer->fresh()))->toBeFalse();
});

it('avisa al vendedor del cliente y a quien envió el enlace (no a los administradores)', function (): void {
    $customer = portalCustomer();
    $seller = userWith(['customers-read']);
    $customer->update(['linked_by' => 'seller', 'seller_id' => $seller->id, 'linker_name' => $seller->fullName()]);
    $admin = actingAsAdmin();
    $actor = portalCustomerManager();
    [$invitation] = customerPortalInvite($customer, $actor);

    expect(collect(CustomerFormInvitations::signedNoticeRecipients($invitation->fresh()->load('version.customer.seller', 'sender')))->pluck('id')->sort()->values()->all())
        ->toBe(collect([$seller->id, $actor->id])->sort()->values()->all());

    // Con el vendedor inactivo el aviso vuelve a los administradores.
    $seller->update(['status' => UserStatus::Inactive]);
    expect(collect(CustomerFormInvitations::signedNoticeRecipients($invitation->fresh()->load('version.customer.seller', 'sender')))->pluck('id')->all())
        ->toContain($admin->id)->not->toContain($seller->id);
});
