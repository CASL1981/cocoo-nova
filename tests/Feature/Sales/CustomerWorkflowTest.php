<?php

use App\Enums\ProviderScope;
use App\Enums\SignatureStep;
use App\Models\Process;
use App\Models\User;
use App\Settings\CompanySettings;
use Database\Seeders\CharacteristicOptionSeeder;
use Database\Seeders\ProcessSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use Modules\Sales\App\Actions\CustomerWorkflow;
use Modules\Sales\App\Enums\CustomerApprover;
use Modules\Sales\App\Enums\CustomerRequestType;
use Modules\Sales\App\Enums\CustomerStatus;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerLegacyUpdate;
use Modules\Sales\App\Models\CustomerVersion;
use Modules\Sales\App\Support\CustomerVersionPdf;

/**
 * Ventas → Clientes (fase 2): verificación y aprobación del formato FO-300-14 / FO-300-36 con firma electrónica,
 * Gerencia en físico o en el sistema, acta del Consejo para asociados, rechazo, devolución, corrección, actualización
 * anual y PDF. Datos ficticios.
 */
beforeEach(function (): void {
    $this->seed([ProcessSeeder::class, CharacteristicOptionSeeder::class]);
});

/** Usuario director del proceso indicado (Comercial o Gerencia). */
function customerDirector(string $processName, array $permissions = ['customers-read']): User
{
    $user = userWith($permissions);
    Process::where('name', $processName)->update(['director_id' => $user->id]);

    return $user;
}

/** Formato de cliente en el estado indicado, con declaraciones aceptadas e ingresos (listo para enviar). */
function customerVersion(CustomerVersionStatus $status = CustomerVersionStatus::Draft, bool $associate = false, bool $pep = false): CustomerVersion
{
    $customer = ($associate ? Customer::factory()->associate() : Customer::factory())->create(['is_pep' => $associate || $pep]);

    return CustomerVersion::factory()->create([
        'customer_id' => $customer->id,
        'status' => $status,
        'is_pep' => $associate || $pep,
        'total_assets' => '100000000', 'total_liabilities' => '20000000', 'total_equity' => '80000000',
        'accepts_truthfulness' => true, 'accepts_data_processing' => true, 'accepts_information_received' => true, 'accepts_funds_origin' => true,
        'approver' => $status === CustomerVersionStatus::Draft ? null : CustomerApprover::for($associate, $associate || $pep),
    ]);
}

function customerShow(User $user, CustomerVersion $version): Testable
{
    return Livewire::actingAs($user)->test('sales::pages.customer-show', ['customer' => $version->customer_id]);
}

it('envía, verifica y aprueba un cliente no PEP por la Dirección Comercial con firmas electrónicas', function (): void {
    $version = customerVersion();
    $commercial = customerDirector(ProviderScope::Commercial->processName());
    $registrar = userWith(['customers-read', 'customers-update']);
    $verifier = userWith(['customers-read', 'customers-process']);

    customerShow($registrar, $version)->sign('submit')->assertHasNoErrors();
    expect($version->refresh()->status)->toBe(CustomerVersionStatus::Verification)
        ->and($version->approver)->toBe(CustomerApprover::Commercial);

    customerShow($verifier, $version)->set('restrictiveListsCheckedOn', now()->toDateString())->call('startVerification')
        ->set('signaturePassword', 'password')->call('confirmSignature')->assertHasNoErrors();
    expect($version->refresh()->status)->toBe(CustomerVersionStatus::Approval);

    customerShow($commercial, $version)->call('startApproval')->set('signaturePassword', 'password')->call('confirmSignature')->assertHasNoErrors();

    $version->refresh();
    $customer = $version->customer->refresh();
    expect($version->status)->toBe(CustomerVersionStatus::Approved)
        ->and($version->approval_in_system)->toBeTrue()
        ->and($customer->status)->toBe(CustomerStatus::Active)
        ->and($customer->current_version_id)->toBe($version->id)
        ->and($customer->next_update_on->toDateString())->toBe(now()->addMonthsNoOverflow(12)->toDateString())
        ->and($version->signatures()->pluck('step')->map->value->sort()->values()->all())
        ->toBe(collect([SignatureStep::CustomerApproval, SignatureStep::Submit, SignatureStep::Verify])->map->value->sort()->values()->all());
});

it('no envía sin las declaraciones obligatorias ni la información financiera', function (): void {
    $version = customerVersion();
    $version->update(['accepts_funds_origin' => false]);
    $workflow = app(CustomerWorkflow::class);

    expect(fn () => $workflow->submit($version, userWith()))->toThrow(ValidationException::class);

    $version->update(['accepts_funds_origin' => true, 'monthly_income' => null]);
    expect(fn () => $workflow->submit($version, userWith()))->toThrow(ValidationException::class)
        ->and($version->refresh()->status)->toBe(CustomerVersionStatus::Draft);
});

it('solo verifica quien tiene el permiso Procesar y el cargo configurado', function (): void {
    $version = customerVersion(CustomerVersionStatus::Verification);
    $allowedPosition = HrCharacteristicOption::factory()->create();
    $settings = app(CompanySettings::class);
    $settings->customer_verifier_positions = [$allowedPosition->id];
    $settings->save();

    $withoutPosition = userWith(['customers-read', 'customers-process']);
    $withPosition = assignPosition(userWith(['customers-read', 'customers-process']), $allowedPosition->id);

    expect($withoutPosition->can('verify', $version->customer))->toBeFalse()
        ->and($withPosition->can('verify', $version->customer->refresh()))->toBeTrue()
        ->and(userWith(['customers-read'])->can('verify', $version->customer))->toBeFalse();
});

it('un cliente PEP pasa por el oficial de cumplimiento y lo aprueba Gerencia en el sistema', function (): void {
    $officer = userWith(['customers-read']);
    $management = customerDirector(Process::GENERAL_MANAGEMENT);
    $settings = app(CompanySettings::class);
    $settings->compliance_officer_id = $officer->id;
    $settings->customer_pep_management_approval = 'system';
    $settings->save();

    $version = customerVersion(CustomerVersionStatus::Verification, pep: true);
    app(CustomerWorkflow::class)->verify($version, userWith(), null, now()->toDateString());
    expect($version->refresh()->status)->toBe(CustomerVersionStatus::Compliance);

    // El director Comercial no aprueba un PEP.
    $commercial = customerDirector(ProviderScope::Commercial->processName());
    expect($commercial->can('certifyCompliance', $version->customer))->toBeFalse();

    customerShow($officer, $version)->sign('certifyCompliance')->assertHasNoErrors();
    expect($version->refresh()->status)->toBe(CustomerVersionStatus::Approval)
        ->and($commercial->can('approve', $version->customer->refresh()))->toBeFalse();

    customerShow($management, $version)->call('startApproval')->set('signaturePassword', 'password')->call('confirmSignature')->assertHasNoErrors();
    expect($version->refresh()->status)->toBe(CustomerVersionStatus::Approved)
        ->and($version->approver)->toBe(CustomerApprover::Management);
});

it('en físico, quien procesa clientes registra la firma de Gerencia y el formato queda aprobado', function (): void {
    $version = customerVersion(CustomerVersionStatus::Approval, pep: true);
    $processor = userWith(['customers-read', 'customers-process']);
    $management = customerDirector(Process::GENERAL_MANAGEMENT);

    expect($management->can('approve', $version->customer))->toBeFalse()
        ->and($processor->can('registerPhysicalApproval', $version->customer))->toBeTrue();

    customerShow($processor, $version)->call('openPhysicalApproval')->assertSet('showPhysicalApproval', true)
        ->set('approvalSignedOn', now()->subDay()->toDateString())->call('registerPhysicalApproval')->assertHasNoErrors();

    $version->refresh();
    expect($version->status)->toBe(CustomerVersionStatus::Approved)
        ->and($version->approval_in_system)->toBeFalse()
        ->and($version->approval_signed_on->toDateString())->toBe(now()->subDay()->toDateString())
        ->and($version->signatureFor(SignatureStep::CustomerApproval))->toBeNull();
});

it('un asociado lo aprueba la Gerencia por el Consejo con el número y la fecha del acta', function (): void {
    $settings = app(CompanySettings::class);
    $settings->customer_pep_management_approval = 'system';
    $settings->save();
    $management = customerDirector(Process::GENERAL_MANAGEMENT);
    $version = customerVersion(CustomerVersionStatus::Approval, associate: true);

    customerShow($management, $version)->call('startApproval')->assertHasErrors(['minutesNumber', 'minutesDate'])->assertSet('showSignature', false);

    customerShow($management, $version)->set('minutesNumber', '045')->set('minutesDate', now()->subDays(3)->toDateString())
        ->call('startApproval')->set('signaturePassword', 'password')->call('confirmSignature')->assertHasNoErrors();

    $version->refresh();
    expect($version->status)->toBe(CustomerVersionStatus::Approved)
        ->and($version->approver)->toBe(CustomerApprover::Council)
        ->and($version->council_minutes_number)->toBe('045')
        ->and($version->council_minutes_date->toDateString())->toBe(now()->subDays(3)->toDateString());
});

it('rechaza con motivo un cliente nuevo y lo corrige de nuevo a Borrador con el mismo número', function (): void {
    $version = customerVersion(CustomerVersionStatus::Verification);
    $verifier = userWith(['customers-read', 'customers-process', 'customers-reverse']);

    customerShow($verifier, $version)->call('reject')->assertHasErrors(['reviewNotes']);
    customerShow($verifier, $version)->set('reviewNotes', 'El RUT no corresponde al cliente.')->call('reject')->assertHasNoErrors();

    expect($version->refresh()->status)->toBe(CustomerVersionStatus::Rejected)
        ->and($version->customer->refresh()->status)->toBe(CustomerStatus::Rejected);

    customerShow($verifier, $version)->call('correctRejected')->assertHasNoErrors();

    expect($version->refresh()->status)->toBe(CustomerVersionStatus::Draft)
        ->and($version->number)->toBe(1)
        ->and($version->rejection_reason)->toBe('El RUT no corresponde al cliente.')
        ->and($version->customer->refresh()->status)->toBe(CustomerStatus::Pending);
});

it('devolver a Borrador anula las firmas y limpia la revisión', function (): void {
    $version = customerVersion();
    $workflow = app(CustomerWorkflow::class);
    $workflow->submit($version, userWith());
    $workflow->verify($version, userWith(), 'Todo en orden', now()->toDateString());

    customerShow(userWith(['customers-read', 'customers-reverse']), $version)->call('returnToDraft')->assertHasNoErrors();

    $version->refresh();
    expect($version->status)->toBe(CustomerVersionStatus::Draft)
        ->and($version->verified_at)->toBeNull()
        ->and($version->approver)->toBeNull()
        ->and($version->signatures()->whereNull('voided_at')->count())->toBe(0)
        ->and($version->signatures()->count())->toBe(2);
});

it('abre la actualización anual copiando la vigente sin cifras financieras y una sola por año', function (): void {
    $version = customerVersion(CustomerVersionStatus::Approved);
    $version->forceFill(['created_at' => now()->subYear()])->save();
    $version->customer->update(['current_version_id' => $version->id, 'status' => CustomerStatus::Active]);
    $version->contacts()->create(['role' => 'billing', 'email' => 'facturacion@example.com']);
    $creator = userWith(['customers-read', 'customers-create']);

    customerShow($creator, $version)->call('startUpdate')->assertHasNoErrors();

    $draft = $version->customer->versions()->where('number', 2)->firstOrFail();
    expect($draft->status)->toBe(CustomerVersionStatus::Draft)
        ->and($draft->request_type)->toBe(CustomerRequestType::Update)
        ->and($draft->monthly_income)->toBeNull()
        ->and($draft->contacts()->count())->toBe(1)
        ->and($creator->can('startUpdate', $version->customer->refresh()))->toBeFalse();
});

it('un cliente de la carga inicial sin formato abre su primer formato como actualización con sus datos básicos', function (): void {
    $customer = Customer::factory()->active()->create(['email' => 'cliente@example.com']);
    CustomerLegacyUpdate::create(['customer_id' => $customer->id, 'year' => 2025]);

    $draft = app(CustomerWorkflow::class)->startUpdate($customer);

    expect($draft->request_type)->toBe(CustomerRequestType::Update)
        ->and($draft->name)->toBe($customer->name)
        ->and($draft->contacts()->first()?->email)->toBe('cliente@example.com');
});

it('las acciones firmadas exigen la contraseña y el PDF se genera para ambos formatos', function (): void {
    $version = customerVersion();

    customerShow(userWith(['customers-read', 'customers-update']), $version)->call('submit')->assertForbidden();

    $natural = CustomerVersion::factory()->create(['customer_id' => Customer::factory()->natural()->create()->id, 'person_type' => 'natural']);

    expect(CustomerVersionPdf::render($version, true))->toStartWith('%PDF')
        ->and(CustomerVersionPdf::render($natural, false))->toStartWith('%PDF');

    customerShow(userWith(['customers-read']), $version)->call('downloadPdf', $version->id)->assertFileDownloaded($version->pdfFileName());
});
