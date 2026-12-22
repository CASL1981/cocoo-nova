<?php

/*
 * Capturas de la guía de usuario: sección Ventas (resources/guide/sales/*.md). Datos ficticios.
 */

use App\Models\EconomicActivity;
use App\Models\GeographicLocation;
use App\Models\Process;
use App\Models\User;
use App\Settings\CompanySettings;
use Database\Seeders\CharacteristicOptionSeeder;
use Database\Seeders\ProcessSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Sales\App\Actions\CustomerFormInvitations;
use Modules\Sales\App\Actions\CustomerWorkflow;
use Modules\Sales\App\Actions\ManageCustomerVersionLines;
use Modules\Sales\App\Actions\SaveCustomerVersion;
use Modules\Sales\App\Enums\CustomerStatus;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerFormInvitation;

/** Lanza un evento de Livewire (abre los modales igual que sus botones) y espera la respuesta. */
function salesGuideDispatch(object $page, string $event, array $params = [], float $seconds = 1.5): void
{
    $page->script('Livewire.dispatch('.json_encode($event).', '.json_encode((object) $params).')');
    $page->wait($seconds);
}

it('genera las capturas de clientes', function (): void {
    $admin = actingAsAdmin();
    $admin->update(['name' => 'Laura', 'lastname' => 'Méndez Ríos', 'email' => 'laura.mendez@empresa.test']);
    $this->actingAs($admin);
    $this->seed(CharacteristicOptionSeeder::class);

    $colombia = GeographicLocation::factory()->create(['code' => 'CO', 'name' => 'Colombia']);
    $department = GeographicLocation::factory()->department($colombia)->create(['code' => '23', 'name' => 'Córdoba']);
    $city = GeographicLocation::factory()->city($department)->create(['code' => '23001', 'name' => 'Montería']);
    $activity = EconomicActivity::create(['code' => '8610', 'description' => 'Actividades de hospitales y clínicas, con internación']);

    $base = [
        'email' => 'compras@ejemplo.test', 'phone' => '3005550101', 'address' => 'Calle 10 # 5-20', 'department_id' => $department->id,
        'municipality_id' => $city->id, 'country_id' => $colombia->id, 'monthly_income' => 250000000,
    ];
    $internal = ['is_associate' => false, 'linked_by' => 'company', 'linker_name' => null, 'price_list' => 'Lista institucional',
        'channel' => 'institutional', 'commercial_segment' => 'Ambulatorio e intrahospitalario'];
    $save = app(SaveCustomerVersion::class);

    $legal = $save->execute([...$base, 'person_type' => 'legal', 'document_type' => 'NIT', 'identification' => '900555111',
        'name' => 'ESE HOSPITAL SAN JORGE DE PRUEBA', 'economic_activity_id' => $activity->id, 'tax_regime' => 'Régimen tributario especial',
        'company_type' => 'Pública', 'legal_representative_name' => 'Andrés Salgado Ruiz', 'legal_representative_document_type' => 'CC',
        'legal_representative_identification' => '10777888', 'total_assets' => 3500000000, 'total_liabilities' => 1200000000,
        'total_equity' => 2300000000, 'accepts_truthfulness' => true, 'accepts_data_processing' => true],
        ['billing' => ['name' => 'Paula Díaz', 'job_title' => 'Contadora', 'phone' => '3005550102', 'email' => 'facturas@ejemplo.test']],
        [...$internal, 'is_associate' => true, 'linked_by' => 'seller', 'seller_id' => User::factory()->create(['name' => 'Jorge', 'lastname' => 'Vendedor Ficticio'])->id]);
    app(ManageCustomerVersionLines::class)->addShareholder($legal, ['document_type' => 'NIT', 'identification' => '800111222',
        'name' => 'DEPARTAMENTO DE PRUEBA', 'legal_representative_name' => 'Marta Ríos', 'legal_representative_identification' => '30111222', 'ownership_percentage' => 100]);

    $save->execute([...$base, 'person_type' => 'natural', 'document_type' => 'CC', 'identification' => '1067111222', 'name' => 'CARLOS PÉREZ GÓMEZ',
        'document_issued_on' => '2008-03-10', 'birth_date' => '1985-01-20', 'education_level' => 'Universitario (pregrado)', 'residence_zone' => 'urban',
        'protection_groups' => ['No aplica'], 'occupation' => 'Independiente', 'independent_activity' => 'Droguería'],
        [], [...$internal, 'price_list' => 'Lista general', 'channel' => 'commercial', 'commercial_segment' => 'Ambulatorio']);
    $legacy = Customer::factory()->active()->create(['name' => 'CLÍNICA DEL RÍO DE PRUEBA SAS', 'commercial_segment' => 'Hospitalario', 'price_list' => null, 'channel' => null]);
    $legacy->legacyUpdates()->createMany([['year' => 2025, 'updated_on' => '2025-07-08'], ['year' => 2024, 'updated_on' => '2024-05-17']]);

    $page = visit('/sales/customers')->resize(1920, 1080);
    $page->wait(2);

    guideShot($page, 'sales-customers/01-list', [
        ['#page_layout tbody tr:first-child td:nth-child(3) a', '1'],
        ['#page_layout thead tr:first-child th:nth-child(5)', '2'],
        ['#page_layout thead tr:first-child th:nth-child(9)', '3'],
        ['#page_layout thead tr:first-child th:nth-child(10)', '4'],
        ['#page_layout thead tr:first-child th:nth-child(11)', '5'],
    ], '#page_layout');

    salesGuideDispatch($page, 'open-customer-edit', ['customerId' => $legal->customer_id]);

    guideShot($page, 'sales-customers/02-form', [
        ['.app-modal.show #customer-person-type', '1'],
        ['.app-modal.show #customer-name', '2'],
        ['.app-modal.show #customer-activity-description', '3'],
    ], '.app-modal.show .modal-content');

    $page->script("(() => { const section = document.querySelector('#customer-internal-section'); section.style.padding = '20px'; section.scrollIntoView({ block: 'center' }); })()");
    $page->wait(1);

    guideShot($page, 'sales-customers/03-internal', [
        ['#customer-is-associate', '1'],
        ['#customer-linked-by', '2'],
        ['#customer-seller', '2'],
        ['#customer-commercial-segment', '3'],
    ], '#customer-internal-section');

    $page = visit('/sales/customers/'.$legal->customer_id)->resize(1920, 1400);
    $page->wait(2);

    guideShot($page, 'sales-customers/04-show', [
        ['#customer-show-edit', '1'],
        ['#customer-shareholders', '2'],
        ['#customer-pep-relatives .document-lines-title', '3'],
        ['#customer-documents .document-lines-title', '4'],
    ], '#page_layout');

    $page->click('#customer-show-internal');
    $page->wait(1.5);
    guideShot($page, 'sales-customers/07-internal-edit', [
        ['.app-modal.show #customer-internal-is-associate', '2'],
        ['.app-modal.show #customer-internal-seller', '2'],
        ['.app-modal.show #customer-internal-price-list', '2'],
        ['.app-modal.show .app-modal-submit', '3'],
    ], '.app-modal.show .modal-content');
});

it('genera las capturas de la verificación y aprobación de clientes', function (): void {
    $admin = actingAsAdmin();
    $admin->update(['name' => 'Laura', 'lastname' => 'Méndez Ríos', 'email' => 'laura.mendez@empresa.test']);
    $this->actingAs($admin);
    $this->seed([CharacteristicOptionSeeder::class, ProcessSeeder::class]);
    Process::where('name', Process::GENERAL_MANAGEMENT)->update(['director_id' => $admin->id]);
    $commercialDirector = User::factory()->create(['name' => 'Ricardo', 'lastname' => 'Torres Ficticio']);
    Process::where('name', 'Comercial')->update(['director_id' => $commercialDirector->id]);
    $settings = app(CompanySettings::class);
    $settings->customer_pep_management_approval = 'system';
    $settings->compliance_officer_id = $admin->id;
    $settings->save();

    $colombia = GeographicLocation::factory()->create(['code' => 'CO', 'name' => 'Colombia']);
    $department = GeographicLocation::factory()->department($colombia)->create(['code' => '23', 'name' => 'Córdoba']);
    $city = GeographicLocation::factory()->city($department)->create(['code' => '23001', 'name' => 'Montería']);
    $activity = EconomicActivity::create(['code' => '4773', 'description' => 'Comercio al por menor de productos farmacéuticos']);
    $save = app(SaveCustomerVersion::class);
    $workflow = app(CustomerWorkflow::class);

    $base = ['person_type' => 'legal', 'document_type' => 'NIT', 'email' => 'compras@ejemplo.test', 'phone' => '3005550101',
        'address' => 'Calle 10 # 5-20', 'department_id' => $department->id, 'municipality_id' => $city->id, 'country_id' => $colombia->id,
        'economic_activity_id' => $activity->id, 'tax_regime' => 'Responsable de IVA', 'company_type' => 'Privada',
        'legal_representative_name' => 'Andrés Salgado Ruiz', 'legal_representative_document_type' => 'CC', 'legal_representative_identification' => '10777888',
        'monthly_income' => 80000000, 'total_assets' => 900000000, 'total_liabilities' => 300000000, 'total_equity' => 600000000,
        'accepts_truthfulness' => true, 'accepts_data_processing' => true, 'accepts_information_received' => true, 'accepts_funds_origin' => true];
    $seller = User::factory()->create(['name' => 'Jorge', 'lastname' => 'Vendedor Ficticio']);
    $internal = ['is_associate' => false, 'linked_by' => 'seller', 'seller_id' => $seller->id, 'price_list' => 'Lista general',
        'channel' => 'commercial', 'commercial_segment' => 'Ambulatorio'];

    // Cliente no asociado enviado a verificación.
    $pending = $save->execute([...$base, 'identification' => '901222333', 'name' => 'DROGUERÍA EL EJEMPLO SAS'], [], $internal);
    $workflow->submit($pending, $admin);

    $page = visit('/sales/customers/'.$pending->customer_id)->resize(1920, 1400);
    $page->wait(2);
    $page->script("document.querySelector('#customer-review').scrollIntoView({ block: 'start' })");
    $page->wait(1);

    guideShot($page, 'sales-customers/05-review', [
        ['#customer-approval-line', '1'],
        ['#customer-restrictive-lists-checked-on', '2'],
        ['#customer-verify', '3'],
        ['#customer-reject', '4'],
    ], '#customer-review');

    // Asociado verificado por Compras y por el oficial de cumplimiento: espera el acta del Consejo.
    $associate = $save->execute([...$base, 'identification' => '900444555', 'name' => 'IPS ASOCIADA DE PRUEBA SAS'], [],
        [...$internal, 'is_associate' => true, 'linked_by' => 'company', 'linker_name' => null, 'price_list' => 'Lista asociados', 'channel' => 'institutional']);
    $workflow->submit($associate, $admin);
    $workflow->verify($associate, $admin, 'RUT y cámara de comercio al día.', now()->toDateString());
    $workflow->certifyCompliance($associate, $admin, 'Asociado sin reportes en listas restrictivas.');

    $page = visit('/sales/customers/'.$associate->customer_id)->resize(1920, 1400);
    $page->wait(2);
    $page->script("document.querySelector('#customer-review').scrollIntoView({ block: 'start' })");
    $page->wait(1);

    guideShot($page, 'sales-customers/06-council', [
        ['#customer-approval-line', '1'],
        ['#customer-minutes-number', '2'],
        ['#customer-approve', '3'],
    ], '#customer-review');
});

it('genera las capturas del enlace del cliente', function (): void {
    Mail::fake();
    $admin = actingAsAdmin();
    $admin->update(['name' => 'Laura', 'lastname' => 'Méndez Ríos', 'email' => 'laura.mendez@empresa.test']);
    $this->actingAs($admin);
    $this->seed([CharacteristicOptionSeeder::class, ProcessSeeder::class]);
    $commercialDirector = User::factory()->create(['name' => 'Ricardo', 'lastname' => 'Torres Ficticio']);
    Process::where('name', 'Comercial')->update(['director_id' => $commercialDirector->id]);

    $colombia = GeographicLocation::factory()->create(['code' => 'CO', 'name' => 'Colombia']);
    $department = GeographicLocation::factory()->department($colombia)->create(['code' => '23', 'name' => 'Córdoba']);
    $city = GeographicLocation::factory()->city($department)->create(['code' => '23001', 'name' => 'Montería']);
    $activity = EconomicActivity::create(['code' => '4773', 'description' => 'Comercio al por menor de productos farmacéuticos']);

    // Formato aprobado del año anterior: este año el cliente actualiza sus datos por el enlace.
    $this->travelTo(now()->subYear());
    $approved = app(SaveCustomerVersion::class)->execute(['person_type' => 'legal', 'document_type' => 'NIT', 'identification' => '901333444',
        'name' => 'DROGUERÍA LA ESPERANZA DE PRUEBA SAS', 'email' => 'compras@esperanza.test', 'phone' => '3005550101', 'address' => 'Calle 22 # 8-15',
        'department_id' => $department->id, 'municipality_id' => $city->id, 'country_id' => $colombia->id, 'economic_activity_id' => $activity->id,
        'tax_regime' => 'Responsable de IVA', 'company_type' => 'Privada', 'legal_representative_name' => 'Sandra Milena Ortiz Ficticia',
        'legal_representative_document_type' => 'CC', 'legal_representative_identification' => '10999888',
        'monthly_income' => 60000000, 'total_assets' => 700000000, 'total_liabilities' => 200000000, 'total_equity' => 500000000,
        'accepts_truthfulness' => true, 'accepts_data_processing' => true, 'accepts_information_received' => true, 'accepts_funds_origin' => true],
        ['billing' => ['name' => 'Paula Díaz Ficticia', 'job_title' => 'Contadora', 'phone' => '3005550102', 'email' => 'facturas@esperanza.test']],
        ['is_associate' => false, 'linked_by' => 'company', 'linker_name' => null, 'price_list' => 'Lista general', 'channel' => 'commercial', 'commercial_segment' => 'Ambulatorio']);
    $approved->update(['status' => CustomerVersionStatus::Approved, 'approved_at' => now()]);
    $customer = $approved->customer;
    $customer->update(['status' => CustomerStatus::Active, 'current_version_id' => $approved->id, 'next_update_on' => now()->addYear(), 'linked_on' => now()]);
    $this->travelBack();

    // 1. Envío masivo desde el listado.
    $page = visit('/sales/customers')->resize(1920, 1080);
    $page->wait(2);
    $page->click('#page_layout tbody tr:first-child td:first-child input');
    $page->wait(1);
    guideShot($page, 'sales-customers-portal/01-bulk', [
        ['#page_layout tbody tr:first-child td:first-child', '1'],
        ['#customers-invite', '2'],
    ], '#page_layout');

    // 2. Botón y ventana del detalle.
    $page = visit('/sales/customers/'.$customer->id)->resize(1920, 1200);
    $page->wait(2);
    $page->click('#customer-show-invite');
    $page->wait(1.5);
    guideShot($page, 'sales-customers-portal/02-invite-modal', [
        ['#customer-invitation-email', '2'],
        ['.app-modal.show .app-modal-submit', '3'],
    ], '.app-modal.show .modal-content');

    // 3. Estado del enlace enviado.
    $page->click('.app-modal.show .app-modal-submit');
    $page->wait(2);
    $page->assertSee('Enviado al cliente');
    $page->script("document.querySelector('#customer-invitation').scrollIntoView({ block: 'center' })");
    $page->wait(1);
    guideShot($page, 'sales-customers-portal/03-invitation-status', [
        ['#customer-invitation strong', '1'],
        ['#customer-invitation-revoke', '2'],
    ], '#customer-invitation');

    // 4. Página pública: el token solo viaja en el correo; para la captura se crea un enlace con token fijo.
    $draft = $customer->openVersion()->firstOrFail();
    app(CustomerFormInvitations::class)->revoke($draft->invitations()->latest('id')->firstOrFail());
    $token = Str::random(64);
    $invitation = CustomerFormInvitation::factory()->withToken($token)->create([
        'customer_version_id' => $draft->id, 'email' => 'facturas@esperanza.test', 'sent_by' => $admin->id,
    ]);

    $page = visit('/sales/customers/form-update/'.$token)->resize(1440, 1000);
    $page->wait(2);
    $page->assertSee('Enviarme el código');
    $page->click('#portal-request-code');
    $page->wait(1.5);
    // El código real llega al correo: la captura fija uno conocido.
    $invitation->update(['code_hash' => Hash::make('482913'), 'code_expires_at' => now()->addMinutes(10), 'code_attempts' => 0]);
    $page->type('#portal-code-input', '482913');
    guideShot($page, 'sales-customers-portal/04-portal-code', [
        ['#portal-code-input', '2'],
        ['#portal-confirm-code', '2'],
    ], '#portal-code');

    // 5. Formulario del cliente (información financiera, que debe diligenciar).
    $page->click('#portal-confirm-code');
    $page->wait(2);
    $page->assertSee('Firmar y enviar');
    $page->script("document.querySelector('#customer-monthly-income').scrollIntoView({ block: 'center' })");
    $page->wait(1);
    guideShot($page, 'sales-customers-portal/05-portal-form', [
        ['#customer-monthly-income', '3'],
        ['#portal-save', '5'],
        ['#portal-sign', '6'],
    ]);

    // 6. Firma con el código.
    $draft->update(['monthly_income' => 65000000, 'total_assets' => 750000000, 'total_liabilities' => 210000000, 'total_equity' => 540000000]);
    $page = visit('/sales/customers/form-update/'.$token)->resize(1440, 1000);
    $page->wait(2);
    $page->click('#portal-sign');
    $page->wait(2.5);
    $page->assertSee('Firmar el formato');
    guideShot($page, 'sales-customers-portal/06-portal-sign', [
        ['#portal-signer', '7'],
        ['#portal-signature-code', '7'],
    ], '.app-modal.show .modal-content');

    // 7. Firma del cliente en el detalle (se firma con el flujo real).
    $invitation->update(['code_hash' => Hash::make('135790'), 'code_expires_at' => now()->addMinutes(10), 'code_attempts' => 0]);
    app(CustomerFormInvitations::class)->sign($invitation->fresh(), '135790');

    $page = visit('/sales/customers/'.$customer->id)->resize(1920, 1400);
    $page->wait(2);
    $page->assertSee('Diligenciado y firmado por el cliente');
    $page->script("document.querySelector('#customer-invitation').scrollIntoView({ block: 'start' })");
    $page->wait(1);
    guideShot($page, 'sales-customers-portal/07-customer-signature', [
        ['#customer-invitation strong', '1'],
        ['#customer-signature', '2'],
        ['#customer-submit', '3'],
    ]);
});
