<?php

use App\Enums\RiskLevel;
use App\Models\EconomicActivity;
use App\Models\GeographicLocation;
use App\Settings\CompanySettings;
use Database\Seeders\CharacteristicOptionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use Modules\Sales\App\Actions\SaveCustomerVersion;
use Modules\Sales\App\Actions\UpdateCustomerInternal;
use Modules\Sales\App\Enums\CustomerContactRole;
use Modules\Sales\App\Enums\CustomerStatus;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\App\Livewire\Customers\CustomerFormModal;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerDocument;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * Ventas → Clientes (fase 1): registro y edición del formato FO-300-14 (natural) / FO-300-36 (jurídica), espacio
 * reservado de la empresa, PEP y riesgo, líneas del Borrador y permisos.
 */
beforeEach(function (): void {
    $this->seed([CharacteristicOptionSeeder::class]);

    $colombia = GeographicLocation::factory()->create(['code' => 'CO', 'name' => 'Colombia']);
    $department = GeographicLocation::factory()->department($colombia)->create(['code' => '23', 'name' => 'Córdoba']);
    $this->catalog = [
        'country' => $colombia,
        'department' => $department,
        'municipality' => GeographicLocation::factory()->city($department)->create(['code' => '23001', 'name' => 'Montería']),
        'activity' => EconomicActivity::create(['code' => '4773', 'description' => 'Comercio al por menor de productos farmacéuticos']),
    ];
});

/** Modal de registro con los datos comunes y el espacio reservado diligenciados. */
function customerModal(array $permissions = ['customers-read', 'customers-create']): Testable
{
    $catalog = test()->catalog;

    return Livewire::actingAs(userWith($permissions))
        ->test(CustomerFormModal::class)
        ->call('openCreate')
        ->set('form.email', 'compras@example.com')
        ->set('form.phone', '3001234567')
        ->set('form.address', 'Calle 1 # 2-3')
        ->set('form.department_id', (string) $catalog['department']->id)
        ->set('form.municipality_id', (string) $catalog['municipality']->id)
        ->set('form.monthly_income', '12000000')
        ->set('form.linked_by', 'company')
        ->set('form.price_list', 'Lista general')
        ->set('form.channel', 'institutional')
        ->set('form.commercial_segment', 'Hospitalario');
}

/** Modal con una persona jurídica completa. */
function legalCustomerModal(): Testable
{
    return customerModal()
        ->set('form.person_type', 'legal')
        ->set('form.document_type', 'NIT')
        ->set('form.identification', '900111222')
        ->set('form.name', 'ESE HOSPITAL DE PRUEBA')
        ->call('selectActivity', (string) test()->catalog['activity']->id)
        ->set('form.tax_regime', 'Responsable de IVA')
        ->set('form.company_type', 'Pública')
        ->set('form.legal_representative_name', 'Laura Gómez')
        ->set('form.legal_representative_document_type', 'CC')
        ->set('form.legal_representative_identification', '10203040')
        ->set('form.total_assets', '500000000')
        ->set('form.total_liabilities', '100000000')
        ->set('form.total_equity', '400000000');
}

/** Modal con una persona natural completa. */
function naturalCustomerModal(): Testable
{
    return customerModal()
        ->set('form.person_type', 'natural')
        ->assertSet('form.document_type', 'CC')
        ->set('form.identification', '1067000111')
        ->set('form.name', 'PEDRO PÉREZ')
        ->set('form.document_issued_on', '2010-05-04')
        ->set('form.birth_date', '1990-02-01')
        ->set('form.education_level', 'Secundaria')
        ->set('form.residence_zone', 'urban')
        ->set('form.protection_groups', ['No aplica'])
        ->set('form.occupation', 'Independiente')
        ->set('form.independent_activity', 'Droguería de barrio');
}

it('niega el listado sin permiso y lo muestra con customers-read', function (): void {
    $this->actingAs(userWith())->get(route('customers.index'))->assertForbidden();
    $this->actingAs(userWith('customers-read'))->get(route('customers.index'))->assertOk()->assertSee('Clientes');
});

it('registra una persona jurídica Pendiente con su formato en Borrador y riesgo bajo', function (): void {
    legalCustomerModal()
        ->set('form.contacts.billing.name', 'Ana Ruiz')
        ->set('form.contacts.billing.job_title', 'Contadora')
        ->set('form.contacts.billing.email', 'factura@example.com')
        ->set('form.orders_reception_schedule', 'Lunes a viernes de 7 a 12')
        ->set('form.accepts_credit_bureau', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $customer = Customer::query()->sole();
    $version = $customer->versions()->sole();

    expect($customer->status)->toBe(CustomerStatus::Pending)
        ->and($customer->identification)->toBe('900111222')
        ->and($customer->price_list)->toBe('Lista general')
        ->and($customer->risk_level)->toBe(RiskLevel::Low)
        ->and($customer->email)->toBe('compras@example.com')
        ->and($version->status)->toBe(CustomerVersionStatus::Draft)
        ->and($version->number)->toBe(1)
        ->and($version->economic_activity_description)->toBe('Comercio al por menor de productos farmacéuticos')
        ->and($version->accepts_credit_bureau)->toBeTrue()
        ->and($version->contacts()->sole()->role)->toBe(CustomerContactRole::Billing);
});

it('una persona natural no PEP queda en riesgo medio y no guarda campos de jurídica', function (): void {
    naturalCustomerModal()
        ->set('form.accepts_credit_bureau', true)
        ->call('save')
        ->assertHasNoErrors();

    $version = CustomerVersion::query()->sole();

    expect($version->risk_level)->toBe(RiskLevel::Medium)
        ->and($version->is_pep)->toBeFalse()
        ->and($version->independent_activity)->toBe('Droguería de barrio')
        // Centrales de riesgo solo existe en el formato jurídico.
        ->and($version->accepts_credit_bureau)->toBeFalse()
        ->and($version->economic_activity_id)->toBeNull();
});

it('todo asociado es PEP y queda en riesgo alto', function (): void {
    legalCustomerModal()->set('form.is_associate', true)->call('save')->assertHasNoErrors();

    $customer = Customer::query()->sole();

    expect($customer->is_associate)->toBeTrue()
        ->and($customer->is_pep)->toBeTrue()
        ->and($customer->risk_level)->toBe(RiskLevel::High);
});

it('calcula PEP con la regla de los dos años del Decreto 830 de 2021', function (): void {
    $this->travelTo('2026-12-22');

    expect(SaveCustomerVersion::evaluatePep(['declares_pep' => true, 'pep_ends_on' => null]))->toBeTrue()
        ->and(SaveCustomerVersion::evaluatePep(['declares_pep' => true, 'pep_ends_on' => '2024-12-22']))->toBeTrue()
        ->and(SaveCustomerVersion::evaluatePep(['declares_pep' => true, 'pep_ends_on' => '2024-12-21']))->toBeFalse()
        ->and(SaveCustomerVersion::evaluatePep(['manages_public_resources' => true]))->toBeTrue()
        ->and(SaveCustomerVersion::evaluatePep(['has_pep_relationship' => true]))->toBeTrue()
        ->and(SaveCustomerVersion::evaluatePep([]))->toBeFalse();
});

it('exige los campos del tipo de persona y el espacio reservado', function (): void {
    customerModal()
        ->set('form.person_type', 'legal')
        ->set('form.identification', '900111333')
        ->set('form.name', 'CLÍNICA SIN DATOS')
        ->set('form.price_list', '')
        ->set('form.linked_by', 'seller')
        ->call('save')
        ->assertHasErrors(['form.economic_activity_id', 'form.tax_regime', 'form.legal_representative_name', 'form.total_assets', 'form.price_list', 'form.seller_id']);

    expect(Customer::query()->count())->toBe(0);
});

it('no repite la identificación de otro cliente, aunque esté eliminado', function (): void {
    Customer::factory()->create(['identification' => '900111222'])->delete();

    legalCustomerModal()->call('save')->assertHasErrors(['form.identification' => 'unique']);
});

it('edita solo el Borrador y deja de permitirlo cuando el formato se envía', function (): void {
    $version = CustomerVersion::factory()->create();
    $editor = userWith(['customers-read', 'customers-update']);

    Livewire::actingAs($editor)->test(CustomerFormModal::class)
        ->call('openEdit', $version->customer_id)
        ->assertSet('form.identification', $version->identification)
        ->assertSet('form.price_list', 'Lista general');

    $version->update(['status' => CustomerVersionStatus::Verification]);

    // Con permiso pero sin Borrador: aviso con el motivo (no 403) y el modal no se abre.
    Livewire::actingAs($editor)->test(CustomerFormModal::class)
        ->call('openEdit', $version->customer_id)
        ->assertStatus(200)
        ->assertSet('show', false)
        ->assertDispatched('toast', fn (string $event, array $params) => str_contains($params['message'], 'solo se edita en Borrador'));

    // Sin permiso de editar sigue siendo 403.
    Livewire::actingAs(userWith(['customers-read']))->test(CustomerFormModal::class)
        ->call('openEdit', $version->customer_id)
        ->assertForbidden();
});

it('agrega accionistas solo en jurídica y sin pasar del 100 %', function (): void {
    $version = CustomerVersion::factory()->create();
    $page = Livewire::actingAs(userWith(['customers-read', 'customers-update']))
        ->test('sales::pages.customer-show', ['customer' => $version->customer_id]);

    $page->set('shareholderForm.document_type', 'CC')->set('shareholderForm.identification', '111')
        ->set('shareholderForm.name', 'Socio Uno')->set('shareholderForm.ownership_percentage', '70')
        ->call('addShareholder')->assertHasNoErrors();

    $page->set('shareholderForm.document_type', 'CC')->set('shareholderForm.identification', '222')
        ->set('shareholderForm.name', 'Socio Dos')->set('shareholderForm.ownership_percentage', '40')
        ->call('addShareholder')->assertHasErrors('shareholderForm.ownership_percentage');

    expect($version->shareholders()->count())->toBe(1);
});

it('registra familiares PEP en ambos formatos y descarta el cargo sin "Es PEP"', function (): void {
    $version = CustomerVersion::factory()->for(Customer::factory()->natural())->create();

    Livewire::actingAs(userWith(['customers-read', 'customers-update', 'customers-process']))
        ->test('sales::pages.customer-show', ['customer' => $version->customer_id])
        ->set('relativeForm.document_type', 'CC')->set('relativeForm.identification', '333')
        ->set('relativeForm.name', 'Marta Pérez')->set('relativeForm.relationship', 'Hermano(a)')
        ->set('relativeForm.is_pep', true)->set('relativeForm.public_office', 'Concejal')
        ->call('addRelative')->assertHasNoErrors()
        ->set('relativeForm.document_type', 'CC')->set('relativeForm.identification', '444')
        ->set('relativeForm.name', 'Luis Pérez')->set('relativeForm.relationship', 'Hijo(a)')
        ->set('relativeForm.public_office', 'Ignorado')
        ->call('addRelative')->assertHasNoErrors();

    expect($version->pepRelatives()->where('is_pep', true)->value('public_office'))->toBe('Concejal')
        ->and($version->pepRelatives()->where('is_pep', false)->value('public_office'))->toBeNull();
});

it('la cámara de comercio exige su fecha y solo PDF; vence a los tres meses', function (): void {
    Storage::fake(CustomerDocument::DISK);
    $version = CustomerVersion::factory()->create();
    $page = Livewire::actingAs(userWith(['customers-read', 'customers-update']))
        ->test('sales::pages.customer-show', ['customer' => $version->customer_id]);

    $page->set('documentForm.type', CustomerDocument::CHAMBER_OF_COMMERCE_TYPE)
        ->set('documentForm.file', UploadedFile::fake()->image('camara.png'))
        ->call('addDocument')
        ->assertHasErrors(['documentForm.issued_on', 'documentForm.file']);

    $page->set('documentForm.type', CustomerDocument::CHAMBER_OF_COMMERCE_TYPE)
        ->set('documentForm.issued_on', now()->subMonths(4)->toDateString())
        ->set('documentForm.file', UploadedFile::fake()->create('camara.pdf', 100, 'application/pdf'))
        ->call('addDocument')
        ->assertHasNoErrors()
        ->assertSee('Vencido');

    $document = $version->documents()->sole();
    Storage::disk(CustomerDocument::DISK)->assertExists($document->path);
});

it('no modifica líneas sin permiso de editar ni con el formato enviado', function (): void {
    $version = CustomerVersion::factory()->submitted()->create();

    Livewire::actingAs(userWith(['customers-read', 'customers-update']))
        ->test('sales::pages.customer-show', ['customer' => $version->customer_id])
        ->set('shareholderForm.identification', '111')->set('shareholderForm.name', 'Socio')->set('shareholderForm.ownership_percentage', '10')
        ->call('addShareholder')
        ->assertForbidden();
});

it('oculta la información financiera y PEP sin customers-process', function (): void {
    $version = CustomerVersion::factory()->create(['monthly_income' => '7654321']);

    Livewire::actingAs(userWith('customers-read'))
        ->test('sales::pages.customer-show', ['customer' => $version->customer_id])
        ->assertDontSee('7.654.321')
        ->assertDontSee('Grupo básico familiar PEP');

    Livewire::actingAs(userWith(['customers-read', 'customers-process']))
        ->test('sales::pages.customer-show', ['customer' => $version->customer_id])
        ->assertSee('7.654.321')
        ->assertSee('Grupo básico familiar PEP');
});

it('solo elimina un cliente nunca aprobado y solo alterna Activo e Inactivo', function (): void {
    $user = userWith(['customers-delete', 'customers-toggle']);
    $pending = CustomerVersion::factory()->create()->customer;
    $approved = Customer::factory()->active()->create();
    $approved->update(['current_version_id' => CustomerVersion::factory()->create(['customer_id' => $approved->id, 'status' => CustomerVersionStatus::Approved])->id]);

    expect($user->can('delete', $pending))->toBeTrue()
        ->and($user->can('delete', $approved))->toBeFalse()
        ->and($user->can('toggle', $pending))->toBeFalse()
        ->and($user->can('toggle', $approved))->toBeTrue();

    $approved->toggleStatus();
    expect($approved->fresh()->status)->toBe(CustomerStatus::Inactive);
});

it('edita el espacio reservado con el formato en cualquier estado sin tocar lo firmado', function (): void {
    $version = CustomerVersion::factory()->create(['status' => CustomerVersionStatus::Approval]);
    $seller = userWith(['customers-read']);
    $editor = userWith(['customers-read', 'customers-update']);

    Livewire::actingAs($editor)->test('sales::pages.customer-show', ['customer' => $version->customer_id])
        ->call('openInternal')->assertSet('showInternal', true)
        ->set('internalForm.linked_by', 'seller')
        ->set('internalForm.seller_id', (string) $seller->id)
        ->set('internalForm.price_list', 'Lista general')
        ->set('internalForm.channel', 'institutional')
        ->call('saveInternal')->assertHasNoErrors()->assertSet('showInternal', false);

    $customer = $version->customer->refresh();
    expect($customer->seller_id)->toBe($seller->id)
        ->and($customer->linker_name)->toBe($seller->fullName())
        ->and($customer->channel?->value)->toBe('institutional')
        ->and($version->refresh()->status)->toBe(CustomerVersionStatus::Approval);

    // Con el formato en revisión no se cambia si es asociado.
    Livewire::actingAs($editor)->test('sales::pages.customer-show', ['customer' => $version->customer_id])
        ->call('openInternal')->set('internalForm.is_associate', true)->call('saveInternal')
        ->assertHasErrors('internalForm.is_associate');
    expect($customer->refresh()->is_associate)->toBeFalse();

    Livewire::actingAs(userWith(['customers-read']))->test('sales::pages.customer-show', ['customer' => $version->customer_id])
        ->call('openInternal')->assertForbidden();
});

it('marcar asociado vuelve PEP y de riesgo alto al cliente y a su Borrador', function (): void {
    $version = CustomerVersion::factory()->create();

    app(UpdateCustomerInternal::class)->execute($version->customer, [
        'is_associate' => true, 'linked_by' => 'company', 'linker_name' => null, 'seller_id' => null,
        'price_list' => 'Lista general', 'channel' => 'commercial', 'commercial_segment' => 'Ambulatorio',
    ]);

    expect($version->customer->refresh()->is_pep)->toBeTrue()
        ->and($version->customer->risk_level)->toBe(RiskLevel::High)
        ->and($version->refresh()->is_pep)->toBeTrue();
});

it('solo ofrece como vendedores a los usuarios con cargo de vendedor configurado', function (): void {
    $sellerPosition = HrCharacteristicOption::factory()->create();
    $seller = assignPosition(userWith(['customers-read']), $sellerPosition->id);
    $other = userWith(['customers-read']);

    expect(Customer::sellerOptions())->toHaveKeys([$seller->id, $other->id]);

    $settings = app(CompanySettings::class);
    $settings->customer_seller_positions = [$sellerPosition->id];
    $settings->save();

    expect(array_keys(Customer::sellerOptions()))->toBe([$seller->id])
        ->and(Customer::sellerOptions($other->id))->toHaveKey($other->id);
});
