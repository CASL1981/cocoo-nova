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
use Modules\Sales\App\Actions\CustomerWorkflow;
use Modules\Sales\App\Actions\ManageCustomerVersionLines;
use Modules\Sales\App\Actions\SaveCustomerVersion;
use Modules\Sales\App\Models\Customer;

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
        [...$internal, 'is_associate' => true]);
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
    $internal = ['is_associate' => false, 'linked_by' => 'seller', 'linker_name' => 'Jorge Vendedor Ficticio', 'price_list' => 'Lista general',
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
