<?php

/*
 * Capturas de la guía de usuario: sección Talento Humano (resources/guide/hr/*.md).
 * Usa los cargos reales del organigrama (no son datos personales) y una lista ficticia.
 */

use App\Models\GeographicLocation;
use App\Models\ServicePoint;
use App\Settings\CompanySettings;
use Modules\HumanResources\App\Enums\ArlRiskLevel;
use Modules\HumanResources\App\Enums\ContractType;
use Modules\HumanResources\App\Models\AcademicRecord;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\ContractNovelty;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\Evaluation;
use Modules\HumanResources\App\Models\EvaluationLevel;
use Modules\HumanResources\App\Models\FamilyMember;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use Modules\HumanResources\Database\Seeders\HrCatalogSeeder;
use Modules\HumanResources\Database\Seeders\PositionSeeder;

/** Hace clic con JavaScript en el primer elemento del selector cuyo texto contiene el indicado. */
function hrGuideClickText(object $page, string $selector, string $text, float $seconds = 1): void
{
    $page->script('[...document.querySelectorAll('.json_encode($selector).')].find((el) => el.textContent.includes('.json_encode($text).')).click()');
    $page->wait($seconds);
}

/** Lanza un evento de Livewire (abre los modales igual que sus botones) y espera la respuesta. */
function hrGuideDispatch(object $page, string $event, array $params = [], float $seconds = 1): void
{
    $page->script('Livewire.dispatch('.json_encode($event).', '.json_encode((object) $params).')');
    $page->wait($seconds);
}

it('genera las capturas de características y cargos', function (): void {
    $admin = actingAsAdmin();
    $admin->update(['name' => 'Laura', 'lastname' => 'Méndez Ríos', 'email' => 'laura.mendez@empresa.test']);
    $this->actingAs($admin);
    $this->seed(PositionSeeder::class);
    HrCharacteristicOption::where('name', 'Coordinador de Compras')->update([
        'functions' => "1. Generar órdenes de compra y enviarlas al proveedor.\n2. Hacer seguimiento a las órdenes hasta recibir los productos.\n3. Mantener actualizada la información de los proveedores.",
    ]);

    $contracts = HrCharacteristic::factory()->create(['name' => 'Tipos de contrato', 'code' => 'contract_type']);
    foreach (['Término fijo', 'Término indefinido', 'Obra o labor', 'Aprendizaje'] as $name) {
        HrCharacteristicOption::factory()->create(['hr_characteristic_id' => $contracts->id, 'name' => $name]);
    }

    $page = visit('/human-resources/characteristics')->resize(1920, 1080);
    $page->wait(2);
    hrGuideClickText($page, '#page_layout tbody tr', 'Cargos', 2);

    guideShot($page, 'hr-characteristics/01-overview', [
        ['#page_layout tr.table-active', '1'],
        ['#page_layout .col-xxl-7 thead tr:nth-child(2) th:nth-child(3)', '2'],
        ['#page_layout .col-xxl-7 thead tr:first-child th:nth-child(4)', '3'],
        ['#page_layout .col-xxl-7 [aria-label="Agregar"]', '4'],
    ], '#page_layout');

    hrGuideDispatch($page, 'open-hr-characteristic-option-edit', [
        'optionId' => HrCharacteristicOption::where('name', 'Coordinador de Compras')->value('id'),
    ]);

    guideShot($page, 'hr-characteristics/02-position-form', [
        ['.app-modal.show #hr-option-name', '1'], ['.app-modal.show #hr-option-process', '2'], ['.app-modal.show #hr-option-parent', '3'],
        ['.app-modal.show #hr-option-functions', '4'],
    ], '.app-modal.show .modal-content');

    $page = visit('/human-resources/characteristics')->resize(1920, 1080);
    hrGuideDispatch($page, 'open-hr-characteristic-edit', ['characteristicId' => HrCharacteristic::where('code', 'positions')->value('id')]);

    guideShot($page, 'hr-characteristics/03-characteristic-form', [
        ['.app-modal.show #hr-characteristic-code', '1'],
    ], '.app-modal.show .modal-content');
});

it('genera las capturas de empleados', function (): void {
    $admin = actingAsAdmin();
    $this->actingAs($admin);
    $this->seed([PositionSeeder::class, HrCatalogSeeder::class]);

    $point = ServicePoint::factory()->create(['code' => '12', 'name' => 'Farmacia Centro']);
    // Ciudad ficticia dentro de Colombia: el formulario solo lista departamentos colombianos.
    $colombia = GeographicLocation::factory()->create(['code' => 'CO', 'name' => 'Colombia']);
    $department = GeographicLocation::factory()->department($colombia)->create(['name' => 'Córdoba']);
    $city = GeographicLocation::factory()->city($department)->create(['name' => 'Montería']);
    $people = [
        ['1067554433', 'VALENTINA', 'MEJÍA CASTRO', 'Auxiliar Servicio Farmacéutico', 'valentina.mejia', 'F'],
        ['1003112244', 'ANDRÉS', 'PÉREZ GÓMEZ', 'Coordinador de Compras', 'andres.perez', 'M'],
        ['78123456', 'CARLOS', 'RUIZ DORIA', 'Director Administrativo', 'carlos.ruiz', 'M'],
        ['1064998877', 'MARÍA', 'GÓMEZ LUNA', 'Auxiliar Administrativo', 'maria.gomez', 'F'],
    ];

    foreach ($people as [$identification, $first, $last, $position, $mail, $gender]) {
        Employee::factory()->create([
            'identification' => $identification, 'first_name' => $first, 'last_name' => $last, 'email' => "{$mail}@correo.test",
            'service_point_id' => $point->id, 'residence_municipality_id' => $city->id, 'address' => 'Calle 27 # 4-15',
            'birth_date' => '1994-06-18', 'military_card_number' => null, 'gender' => $gender,
            'position_id' => HrCharacteristicOption::where('name', $position)->value('id') ?? HrCharacteristicOption::factory()->position()->create(['name' => $position])->id,
            'institutional_email' => $identification === '1067554433' ? 'farmaciacentro@empresa.test' : null,
        ]);
    }

    $page = visit('/human-resources/employees')->resize(1920, 1080);
    $page->wait(2);

    guideShot($page, 'hr-employees/01-list', [
        ['thead tr:nth-child(2) th:nth-child(3)', '1'], ['thead tr:first-child th:nth-child(4)', '2'],
        ['thead tr:first-child th:nth-child(9)', '3'], ['thead tr:nth-child(2) th:nth-child(10)', '4'],
    ], '#page_layout');

    $page = visit('/human-resources/employees')->resize(1920, 2000);
    $page->wait(2);
    hrGuideDispatch($page, 'open-employee-edit', ['employeeId' => Employee::where('identification', '1067554433')->value('id')], 2);

    guideShot($page, 'hr-employees/02-form', [
        ['.app-modal.show #employee-identification', '1'], ['.app-modal.show #employee-email', '2'],
        ['.app-modal.show #employee-gender', '3'], ['.app-modal.show #employee-military-number', '4'],
        ['.app-modal.show #employee-position', '5'], ['.app-modal.show #employee-photo', '6'],
    ], '.app-modal.show .modal-content');
});

it('genera las capturas de la hoja de vida', function (): void {
    $admin = actingAsAdmin();
    $this->actingAs($admin);
    $this->seed([PositionSeeder::class, HrCatalogSeeder::class]);

    $point = ServicePoint::factory()->create(['code' => '12', 'name' => 'Farmacia Centro']);
    $colombia = GeographicLocation::factory()->create(['code' => 'CO', 'name' => 'Colombia']);
    $department = GeographicLocation::factory()->department($colombia)->create(['name' => 'Córdoba']);
    $city = GeographicLocation::factory()->city($department)->create(['name' => 'Montería']);

    $employee = Employee::factory()->create([
        'identification' => '1067554433', 'first_name' => 'VALENTINA', 'last_name' => 'MEJÍA CASTRO', 'email' => 'valentina.mejia@correo.test',
        'service_point_id' => $point->id, 'residence_municipality_id' => $city->id, 'birth_municipality_id' => $city->id,
        'address' => 'Calle 27 # 4-15', 'birth_date' => '1994-06-18', 'gender' => 'F', 'military_card_number' => null, 'children_count' => 2,
        'position_id' => HrCharacteristicOption::where('name', 'Auxiliar Servicio Farmacéutico')->value('id')
            ?? HrCharacteristicOption::factory()->position()->create(['name' => 'Auxiliar Servicio Farmacéutico'])->id,
    ]);

    FamilyMember::factory()->for($employee)->create(['name' => 'SOFÍA ROMERO MEJÍA', 'kinship' => 'Hijo(a)', 'document_type' => 'TI',
        'identification' => '1067998877', 'birth_date' => '2016-02-11', 'education_level' => 'Primaria', 'occupation' => 'Estudiante', 'phone' => null]);
    FamilyMember::factory()->for($employee)->create(['name' => 'TOMÁS ROMERO MEJÍA', 'kinship' => 'Hijo(a)', 'document_type' => 'RC',
        'identification' => '1067554400', 'birth_date' => '2020-09-03', 'education_level' => 'Ninguno', 'occupation' => null, 'phone' => null]);
    FamilyMember::factory()->for($employee)->create(['name' => 'ROSA CASTRO DÍAZ', 'kinship' => 'Madre', 'document_type' => 'CC',
        'identification' => '34987654', 'birth_date' => '1968-12-01', 'education_level' => 'Secundaria', 'occupation' => 'Independiente',
        'phone' => '3104567890', 'illness' => 'Hipertensión']);

    $page = visit('/human-resources/employees/'.$employee->id)->resize(1600, 1300);
    $page->wait(2);

    guideShot($page, 'hr-employee-resume/01-overview', [
        ['.document-header', '1'], ['#employee-resume-tabs', '2'], ['.card-body .table-actions', '3'],
    ], '#page_layout');

    hrGuideDispatch($page, 'open-family-member-create', [], 1.5);
    $page->type('#family-name', 'Andrés Romero Gil');
    $page->select('#family-kinship', 'Cónyuge o compañero(a)');
    $page->select('#family-document-type', 'CC');
    $page->type('#family-identification', '1067112233');

    guideShot($page, 'hr-employee-resume/02-family-form', [
        ['.app-modal.show #family-name', '1'], ['.app-modal.show #family-document-type', '2'], ['.app-modal.show #family-illness', '3'],
    ], '.app-modal.show .modal-content');

    Evaluation::factory()->for($employee)->create(['type' => 'annual', 'period_start' => '2024-01-01', 'period_end' => '2024-12-31',
        'evaluated_on' => '2025-01-20', 'result' => '3.80', 'interpretation' => 'Aceptable', 'interpretation_color' => 'warning']);
    Evaluation::factory()->for($employee)->create(['type' => 'annual', 'period_start' => '2025-01-01', 'period_end' => '2025-12-31',
        'evaluated_on' => '2026-01-22', 'result' => '4.30', 'interpretation' => 'Satisfactorio', 'interpretation_color' => 'success']);

    $page = visit('/human-resources/employees/'.$employee->id.'?tab=evaluations')->resize(1600, 1100);
    $page->wait(2);
    hrGuideDispatch($page, 'open-evaluation-create', [], 1.5);
    $page->select('#evaluation-type', 'periodic');
    $page->type('#evaluation-period-start', '2026-01-01');
    $page->type('#evaluation-period-end', '2026-06-30');
    $page->type('#evaluation-date', '2026-07-15');
    $page->type('#evaluation-result', '2.85');
    $page->wait(1.5);

    guideShot($page, 'hr-employee-resume/04-evaluation-form', [
        ['.app-modal.show #evaluation-type', '1'], ['.app-modal.show #evaluation-result', '2'], ['.app-modal.show #evaluation-interpretation', '3'],
    ], '.app-modal.show .modal-content');

    $page = visit('/human-resources/employees/'.$employee->id.'?tab=demographics')->resize(1600, 1100);
    $page->wait(2);
    $page->check('#demographics-group-2');

    guideShot($page, 'hr-employee-resume/03-demographics', [
        ['#employee-demographics .form-section:first-of-type', '1'], ['#employee-demographics .form-section:nth-of-type(2)', '2'], ['#demographics-save', '3'],
    ], '.card:has(#employee-demographics)');
});

it('genera las capturas de los niveles de evaluación', function (): void {
    $this->actingAs(actingAsAdmin());
    $this->seed(HrCatalogSeeder::class);
    EvaluationLevel::query()->where('name', 'Satisfactorio')->update(['max_result' => '4.49']);

    $page = visit('/human-resources/evaluation-levels')->resize(1600, 1000);
    $page->wait(1.5);

    guideShot($page, 'hr-evaluation-levels/01-list', [
        ['.card-body table', '1'], ['#evaluation-levels-coverage', '2'],
    ], '#page_layout');

    hrGuideDispatch($page, 'open-evaluation-level-create', [], 1.5);
    $page->type('#evaluation-level-name', 'Sobresaliente');
    $page->type('#evaluation-level-min', '4.50');
    $page->type('#evaluation-level-max', '5.00');
    $page->select('#evaluation-level-color', 'info');

    guideShot($page, 'hr-evaluation-levels/02-form', [
        ['.app-modal.show #evaluation-level-name', '1'], ['.app-modal.show #evaluation-level-min', '2'], ['.app-modal.show #evaluation-level-color', '3'],
    ], '.app-modal.show .modal-content');
});

it('genera las capturas de los contratos de trabajo', function (): void {
    $this->actingAs(actingAsAdmin());
    $this->seed([PositionSeeder::class, HrCatalogSeeder::class]);

    // Empresa y representante legal ficticios (los imprime el PDF; aquí solo se muestran en pantalla).
    $settings = app(CompanySettings::class);
    $settings->legal_representative_name = 'LAURA PATRICIA NIETO RÍOS';
    $settings->legal_representative_identification = '30.111.222';
    $settings->save();

    $point = ServicePoint::factory()->create(['code' => '12', 'name' => 'Farmacia Centro']);
    $colombia = GeographicLocation::factory()->create(['code' => 'CO', 'name' => 'Colombia']);
    $department = GeographicLocation::factory()->department($colombia)->create(['name' => 'Córdoba']);
    $city = GeographicLocation::factory()->city($department)->create(['name' => 'Montería']);
    $people = [
        ['1067554433', 'VALENTINA', 'MEJÍA CASTRO', 'Auxiliar Servicio Farmacéutico', ContractType::FixedTerm, 2100000],
        ['1003112244', 'ANDRÉS', 'PÉREZ GÓMEZ', 'Coordinador de Compras', ContractType::Indefinite, 3800000],
        ['78123456', 'CARLOS', 'RUIZ DORIA', 'Director Administrativo', ContractType::IndefiniteTrust, 6500000],
        ['1064998877', 'MARÍA', 'GÓMEZ LUNA', 'Auxiliar Administrativo', ContractType::WorkLabor, 1900000],
    ];

    foreach ($people as [$identification, $first, $last, $position, $type, $salary]) {
        $positionId = HrCharacteristicOption::where('name', $position)->value('id') ?? HrCharacteristicOption::factory()->position()->create(['name' => $position])->id;
        $employee = Employee::factory()->create([
            'identification' => $identification, 'first_name' => $first, 'last_name' => $last, 'email' => "{$identification}@correo.test",
            'service_point_id' => $point->id, 'residence_municipality_id' => $city->id, 'position_id' => $positionId,
        ]);
        Contract::factory()->create([
            'employee_id' => $employee->id, 'contract_type' => $type, 'position_id' => $positionId, 'service_point_id' => $point->id,
            'work_municipality_id' => $city->id, 'salary' => $salary, 'hiring_date' => '2026-02-01',
            'end_date' => $type === ContractType::FixedTerm ? '2026-12-31' : null, 'probation_days' => $type === ContractType::FixedTerm ? 60 : null,
            'job' => $type === ContractType::WorkLabor ? 'Inventario general de bodega 2026' : null,
        ]);
    }

    // Un empleado sin contrato, para el formulario de contrato nuevo.
    Employee::factory()->create([
        'identification' => '1065123987', 'first_name' => 'JULIÁN', 'last_name' => 'TORRES VEGA', 'email' => 'julian.torres@correo.test',
        'service_point_id' => $point->id, 'residence_municipality_id' => $city->id,
        'position_id' => HrCharacteristicOption::where('name', 'Auxiliar Administrativo')->value('id'),
    ]);

    $page = visit('/human-resources/contracts')->resize(1920, 1000);
    $page->wait(2);

    guideShot($page, 'hr-contracts/01-list', [
        ['thead tr:first-child th:nth-child(4)', '1'], ['thead tr:first-child th:nth-child(9)', '2'],
        ['thead tr:nth-child(2) th:nth-child(10)', '3'], ['#contracts-detail', '4'],
    ], '#page_layout');

    $page = visit('/human-resources/contracts')->resize(1920, 1500);
    $page->wait(2);
    hrGuideDispatch($page, 'open-contract-create', ['employeeId' => Employee::where('identification', '1065123987')->value('id')], 2);
    $page->select('#contract-type', ContractType::FixedTerm->value);
    $page->wait(1.5);
    $page->type('#contract-hiring-date', '2026-12-01');
    $page->type('#contract-end-date', '2027-05-31');
    $page->type('#contract-probation', '60');
    $page->type('#contract-salary', '1900000');
    $page->type('#contract-functions', '1. Recibir y radicar la correspondencia. 2. Organizar el archivo de gestión. 3. Apoyar las requisiciones de papelería.');
    $page->select('#contract-schedule', 'Lunes a viernes');
    $page->wait(1);

    guideShot($page, 'hr-contracts/02-form', [
        ['.app-modal.show #contract-type', '1'], ['.app-modal.show #contract-end-date', '2'],
        ['.app-modal.show #contract-position', '3'], ['.app-modal.show #contract-salary', '4'],
    ], '.app-modal.show .modal-content');

    $contract = Contract::query()->where('identification', '1067554433')->sole();
    $page = visit('/human-resources/contracts/'.$contract->uuid)->resize(1600, 1000);
    $page->wait(2);

    guideShot($page, 'hr-contracts/03-show', [
        ['#contract-show-pdf', '1'], ['#contract-show-terminate', '2'], ['#contract-show-edit', '3'],
    ], '#page_layout');

    $page->click('#contract-show-terminate');
    $page->wait(1.5);
    $page->type('#contract-retirement-reason', 'Renuncia voluntaria');

    guideShot($page, 'hr-contracts/04-terminate', [
        ['.app-modal.show #contract-retired-on', '1'], ['.app-modal.show #contract-retirement-reason', '2'],
    ], '.app-modal.show .modal-content');

    // Seguridad social y novedades: la del ingreso (cerrada) y la vigente, con entidades sembradas.
    ContractNovelty::factory()->for($contract)->create([
        'starts_on' => '2026-02-01', 'ends_on' => '2026-06-30', 'salary' => 2100000, 'eps' => 'Nueva EPS', 'pension_fund' => 'Colpensiones',
        'severance_fund' => 'Porvenir', 'arl' => 'Positiva', 'arl_risk_level' => ArlRiskLevel::I,
    ]);
    ContractNovelty::factory()->for($contract)->create([
        'starts_on' => '2026-07-01', 'salary' => 2300000, 'eps' => 'Nueva EPS', 'pension_fund' => 'Colpensiones',
        'severance_fund' => 'Porvenir', 'arl' => 'Positiva', 'arl_risk_level' => ArlRiskLevel::I,
    ]);

    $page = visit('/human-resources/contracts/'.$contract->uuid)->resize(1600, 1400);
    $page->wait(2);

    guideShot($page, 'hr-contracts/05-novelties', [
        ['#contract-novelties [aria-label="Agregar"]', '1'], ['#contract-novelties tbody tr:nth-child(1) td:nth-child(2)', '2'],
        ['#contract-show-entry-pdf', '3'],
    ], '#page_layout');

    hrGuideDispatch($page, 'open-contract-novelty-create', [], 2);
    $page->type('#novelty-starts-on', '2026-10-01');
    $page->wait(1);

    guideShot($page, 'hr-contracts/06-novelty-form', [
        ['.app-modal.show #novelty-starts-on', '1'], ['.app-modal.show #novelty-ends-on', '2'],
        ['.app-modal.show #novelty-salary', '3'], ['.app-modal.show #novelty-eps', '4'], ['.app-modal.show #novelty-risk', '5'],
    ], '.app-modal.show .modal-content');
});

it('genera la captura de los indicadores de talento humano', function (): void {
    $this->travelTo('2026-06-15 09:00');
    $this->seed([HrCatalogSeeder::class, PositionSeeder::class]);
    $admin = actingAsAdmin();
    $this->actingAs($admin);

    $positions = HrCharacteristicOption::query()->whereHas('characteristic', fn ($query) => $query->where('code', HrCharacteristic::POSITIONS_CODE))
        ->with('process')->orderBy('id')->take(6)->get();
    $points = [
        ServicePoint::factory()->create(['name' => 'OFICINA CENTRAL', 'abbreviation' => 'OFC']),
        ServicePoint::factory()->create(['name' => 'FARMACIA CENTRO', 'abbreviation' => 'CEN']),
        ServicePoint::factory()->create(['name' => 'FARMACIA NORTE', 'abbreviation' => 'NOR']),
    ];
    $names = [['VALENTINA', 'MEJÍA CASTRO', 'F'], ['ANDRÉS', 'PÉREZ GÓMEZ', 'M'], ['LAURA', 'RÍOS DÍAZ', 'F'], ['CARLOS', 'TORRES LUNA', 'M'],
        ['MARÍA', 'SALAS VEGA', 'F'], ['JUAN', 'MORA RUIZ', 'M'], ['SOFÍA', 'LARA PINTO', 'F'], ['DIEGO', 'CRUZ SOTO', 'M'], ['ANA', 'GIL PRADO', 'F']];

    foreach ($names as $i => [$first, $last, $gender]) {
        $employee = Employee::factory()->create([
            'first_name' => $first, 'last_name' => $last, 'gender' => $gender, 'birth_date' => (1970 + $i * 4).'-0'.($i % 3 === 0 ? 6 : 3).'-'.(10 + $i),
            'position_id' => $positions[$i % 6]->id, 'service_point_id' => $points[$i % 3]->id,
        ]);
        $fixed = $i % 3 === 1;
        $contract = Contract::factory()->create([
            'employee_id' => $employee->id, 'position_id' => $employee->position_id, 'service_point_id' => $employee->service_point_id,
            'contract_type' => $fixed ? ContractType::FixedTerm : ContractType::Indefinite, 'hiring_date' => (2014 + $i).'-02-01',
            'end_date' => $fixed ? '2026-0'.(7 + ($i % 2)).'-15' : null, 'probation_days' => 60,
        ]);
        ContractNovelty::factory()->create(['contract_id' => $contract->id, 'starts_on' => $contract->hiring_date->format('Y-m-d'), 'arl_risk_level' => $i % 4 === 0 ? ArlRiskLevel::II : ArlRiskLevel::I]);
        Evaluation::factory()->create(['employee_id' => $employee->id, 'evaluated_on' => '2026-0'.(5 + $i % 2).'-0'.(1 + $i % 8), 'result' => 3.2 + ($i % 5) * 0.4,
            'interpretation' => $i % 5 > 1 ? 'Satisfactorio' : 'Aceptable', 'interpretation_color' => $i % 5 > 1 ? 'success' : 'warning']);
    }
    $retired = Employee::factory()->inactive()->create(['first_name' => 'PEDRO', 'last_name' => 'RUIZ ARIAS', 'service_point_id' => $points[0]->id]);
    Contract::factory()->terminated()->create(['employee_id' => $retired->id, 'service_point_id' => $points[0]->id, 'hiring_date' => '2023-03-01', 'retired_on' => '2026-05-20', 'retirement_reason' => 'Renuncia voluntaria']);
    foreach (Employee::query()->where('status', 'active')->orderBy('id')->get() as $i => $employee) {
        AcademicRecord::factory()->create(['employee_id' => $employee->id, 'education_level' => ['Profesional', 'Técnico', 'Tecnólogo', 'Especialización'][$i % 4]]);
    }

    $page = visit('/indicators/human-resources')->resize(1600, 2600);
    $page->assertSee('Indicadores · Talento Humano');
    $page->wait(2);
    guideShot($page, 'start-indicators/04-human-resources', [
        ['#kpi-hr-turnover', '1'],
        ['#kpi-hr-expiring', '2'],
        ['#chart-hr-processes', '3'],
        ['#list-hr-birthdays', '4'],
        ['#chart-hr-evaluation-levels', '5'],
    ]);
});
