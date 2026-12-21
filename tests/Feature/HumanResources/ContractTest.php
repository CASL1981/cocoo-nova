<?php

use App\Enums\Status;
use App\Models\GeographicLocation;
use App\Settings\CompanySettings;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\HumanResources\App\Actions\ContractWorkflow;
use Modules\HumanResources\App\Enums\ContractStatus;
use Modules\HumanResources\App\Enums\ContractType;
use Modules\HumanResources\App\Livewire\Contracts\ContractFormModal;
use Modules\HumanResources\App\Livewire\Contracts\ContractTerminateModal;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Support\ContractPdf;
use Modules\HumanResources\Database\Seeders\HrCatalogSeeder;

beforeEach(function (): void {
    $this->seed(HrCatalogSeeder::class);
});

/** Usuario con toda la línea de contratos y los datos sensibles de empleados (ve el salario). */
function contractUser(array $extra = []): object
{
    return userWith(['employee-contracts-read', 'employee-contracts-create', 'employee-contracts-update', 'employee-contracts-process',
        'employee-contracts-reverse', 'employees-read', 'employees-process', ...$extra]);
}

/** Llena el modal con un contrato indefinido válido para el empleado. */
function fillContract(object $component, Employee $employee): object
{
    $city = GeographicLocation::query()->findOrFail($employee->residence_municipality_id);

    return $component
        ->set('form.contract_type', ContractType::Indefinite->value)
        ->set('form.hiring_date', '2026-03-01')
        ->set('form.position_id', (string) $employee->position_id)
        ->set('form.service_point_id', (string) $employee->service_point_id)
        ->set('form.department_id', (string) $city->parent_id)
        ->set('form.work_municipality_id', (string) $city->id)
        ->set('form.salary', '2500000')
        ->set('form.work_schedule', 'Lunes a viernes');
}

it('abre Contratos y su detalle con el permiso de lectura', function (): void {
    $contract = Contract::factory()->create();

    $this->actingAs(userWith('employee-contracts-read'))->get(route('employee-contracts.index'))->assertOk()->assertSee($contract->full_name);
    $this->actingAs(userWith('employee-contracts-read'))->get(route('employee-contracts.show', $contract))->assertOk()->assertSee($contract->position_name);
    $this->actingAs(userWith('employees-read'))->get(route('employee-contracts.index'))->assertForbidden();

    // El detalle se abre por uuid (RN-07), no por el id consecutivo.
    expect(route('employee-contracts.show', $contract))->toContain($contract->uuid);
});

it('crea el contrato desde Empleados con los datos propuestos del empleado y copia identificación, nombre y cargo', function (): void {
    $employee = Employee::factory()->create();

    $component = Livewire::actingAs(contractUser())->test(ContractFormModal::class)
        ->call('openCreate', $employee->id)
        ->assertSet('form.position_id', (string) $employee->position_id)
        ->assertSet('form.work_municipality_id', (string) $employee->residence_municipality_id);

    fillContract($component, $employee)->call('save')->assertHasNoErrors()->assertDispatched('contract-saved');

    $contract = Contract::query()->sole();
    expect($contract->employee_id)->toBe($employee->id)
        ->and($contract->identification)->toBe($employee->identification)
        ->and($contract->full_name)->toBe($employee->fullName())
        ->and($contract->position_name)->toBe($employee->position->name)
        ->and($contract->salary)->toBe(2500000)
        ->and($contract->status)->toBe(ContractStatus::Active)
        ->and($contract->uuid)->not->toBeEmpty();
});

it('no crea un segundo contrato activo ni un contrato para un empleado inactivo', function (): void {
    $employee = Employee::factory()->create();
    Contract::factory()->create(['employee_id' => $employee->id]);

    expect(fn () => app(ContractWorkflow::class)->save(['employee_id' => $employee->id, 'contract_type' => ContractType::Indefinite,
        'hiring_date' => '2026-03-01', 'position_id' => $employee->position_id, 'service_point_id' => $employee->service_point_id,
        'work_municipality_id' => $employee->residence_municipality_id, 'salary' => 2000000]))
        ->toThrow(ValidationException::class, 'El empleado ya tiene un contrato activo.');

    $inactive = Employee::factory()->inactive()->create();

    Livewire::actingAs(contractUser())->test(ContractFormModal::class)
        ->call('openCreate', $inactive->id)
        ->assertSet('show', false);

    expect(Contract::query()->count())->toBe(1);
});

it('exige terminación antes de un año y período de prueba en término fijo, y la labor en obra o labor', function (): void {
    $employee = Employee::factory()->create();
    $component = fillContract(Livewire::actingAs(contractUser())->test(ContractFormModal::class)->call('openCreate', $employee->id), $employee);

    $component->set('form.contract_type', ContractType::FixedTerm->value)
        ->call('save')->assertHasErrors(['form.end_date', 'form.probation_days']);

    $component->set('form.end_date', '2027-03-01')->set('form.probation_days', '60')
        ->call('save')->assertHasErrors('form.end_date');

    $component->set('form.contract_type', ContractType::WorkLabor->value)->call('save')->assertHasErrors('form.job');

    $component->set('form.contract_type', ContractType::FixedTerm->value)->set('form.end_date', '2026-08-31')
        ->call('save')->assertHasNoErrors();

    expect(Contract::query()->sole()->termLabel())->toBe('6 mes(es)');
});

it('sin datos sensibles no crea contratos y al editar conserva el salario sin mostrarlo', function (): void {
    $contract = Contract::factory()->create(['salary' => 3100000]);
    $user = userWith(['employee-contracts-read', 'employee-contracts-create', 'employee-contracts-update']);

    Livewire::actingAs($user)->test(ContractFormModal::class)->call('openCreate')->assertForbidden();

    Livewire::actingAs($user)->test(ContractFormModal::class)
        ->call('openEdit', $contract->id)
        ->assertSet('form.salary', null)
        ->set('form.observations', 'Cambio de jornada')
        ->call('save')->assertHasNoErrors();

    expect($contract->fresh()->salary)->toBe(3100000)->and($contract->fresh()->observations)->toBe('Cambio de jornada');

    $this->actingAs($user)->get(route('employee-contracts.index'))->assertOk()->assertDontSee('3.100.000');
});

it('termina el contrato con fecha y motivo, lo bloquea y lo reabre', function (): void {
    $contract = Contract::factory()->create(['hiring_date' => '2026-01-10']);
    $user = contractUser();

    Livewire::actingAs($user)->test(ContractTerminateModal::class)
        ->call('openTerminate', $contract->id)
        ->set('retiredOn', '2026-01-05')->set('retirementReason', 'Renuncia')
        ->call('terminate')->assertHasErrors('retiredOn')
        ->set('retiredOn', '2026-11-30')
        ->call('terminate')->assertHasNoErrors();

    $contract->refresh();
    expect($contract->status)->toBe(ContractStatus::Terminated)->and($contract->retirement_reason)->toBe('Renuncia')
        ->and($user->can('update', $contract))->toBeFalse()
        ->and($user->can('reopen', $contract))->toBeTrue();

    Livewire::actingAs($user)->test('humanresources::pages.contract-show', ['contract' => $contract])
        ->call('reopen')->assertHasNoErrors();

    expect($contract->fresh()->status)->toBe(ContractStatus::Active)->and($contract->fresh()->retired_on)->toBeNull();
});

it('no reabre si el empleado ya tiene otro contrato activo y nunca elimina contratos', function (): void {
    $old = Contract::factory()->terminated()->create();
    Contract::factory()->create(['employee_id' => $old->employee_id]);
    $user = contractUser(['employee-contracts-delete']);

    expect($user->can('reopen', $old))->toBeFalse()
        ->and($user->can('delete', $old))->toBeFalse();
});

it('no inactiva un empleado con contrato activo', function (): void {
    $contract = Contract::factory()->create();
    $employee = $contract->employee;
    $user = userWith(['employees-read', 'employees-toggle']);

    expect($user->can('toggle', $employee))->toBeFalse();

    Livewire::actingAs($user)->test('humanresources::pages.employee-index')
        ->set('selected', [$employee->id])->call('toggleSelected');

    expect($employee->fresh()->status)->toBe(Status::Active);

    app(ContractWorkflow::class)->terminate($contract, now()->format('Y-m-d'), 'Fin de la relación');

    expect($user->can('toggle', $employee->fresh()))->toBeTrue();
});

it('genera el PDF de cada tipo con los datos de la empresa y del representante legal', function (ContractType $type): void {
    $settings = app(CompanySettings::class);
    $settings->legal_name = 'EMPRESA FICTICIA S.A.S.';
    $settings->nit = '900123456';
    $settings->city = 'Sincelejo';
    $settings->legal_representative_name = 'REPRESENTANTE DE PRUEBA';
    $settings->legal_representative_identification = '12.345.678';
    $settings->save();

    $contract = Contract::factory()->create([
        'contract_type' => $type, 'salary' => 3000000, 'hiring_date' => '2026-02-01',
        'end_date' => $type === ContractType::FixedTerm ? '2026-07-31' : null,
        'probation_days' => $type === ContractType::FixedTerm ? 60 : null,
        'job' => $type === ContractType::WorkLabor ? 'Inventario anual' : null,
    ]);

    $html = view($type->template(), ContractPdf::data($contract))->render();

    expect($html)->toContain('EMPRESA FICTICIA S.A.S.')
        ->toContain('900.123.456-'.ContractPdf::verificationDigit('900123456'))
        ->toContain('REPRESENTANTE DE PRUEBA')
        ->toContain('SINCELEJO')
        ->toContain('$ 3.000.000')
        ->toContain('01 de FEBRERO de 2026')
        ->toContain(e($contract->full_name))
        ->not->toContain('COODESCOR')
        ->not->toContain('REPRESENTANTE FICTICIO')
        ->not->toContain('[');

    if ($type === ContractType::FixedTerm) {
        expect($html)->toContain('6 mes(es)')->toContain('31 de JULIO de 2026');
    }

    expect(ContractPdf::render($contract))->toStartWith('%PDF');
})->with(ContractType::cases());

it('descarga el PDF solo con datos sensibles', function (): void {
    $contract = Contract::factory()->create();

    Livewire::actingAs(userWith(['employee-contracts-read']))->test('humanresources::pages.contract-show', ['contract' => $contract])
        ->call('downloadPdf')->assertForbidden();

    Livewire::actingAs(contractUser())->test('humanresources::pages.contract-show', ['contract' => $contract])
        ->call('downloadPdf')->assertFileDownloaded(ContractPdf::fileName($contract));
});

it('calcula el dígito de verificación del NIT como la DIAN', function (): void {
    expect(ContractPdf::formatNit('812001561'))->toBe('812.001.561-0')
        ->and(ContractPdf::formatNit('800197268-4'))->toBe('800.197.268-4')
        ->and(ContractPdf::verificationDigit('800197268'))->toBe(4);
});

it('un contrato cuenta como uso del cargo y de la sede', function (): void {
    $contract = Contract::factory()->create();
    $admin = actingAsAdmin();

    expect($admin->can('delete', $contract->position))->toBeFalse()
        ->and($contract->servicePoint->usageReason())->not->toBeNull();
});

it('llena en el PDF dirección, teléfono, nacimiento y expedición aunque el empleado venga cargado a medias', function (): void {
    $birth = GeographicLocation::factory()->city()->create(['name' => 'Cereté']);
    $expedition = GeographicLocation::factory()->city()->create(['name' => 'Lorica']);
    $employee = Employee::factory()->create([
        'address' => 'Calle 10 # 5-20', 'mobile_phone' => '3001234567', 'birth_date' => '1990-04-15',
        'birth_municipality_id' => $birth->id, 'expedition_municipality_id' => $expedition->id,
    ]);
    $contract = Contract::factory()->create(['employee_id' => $employee->id]);

    // Como lo carga el detalle del contrato: solo id y estado del empleado.
    $partial = Contract::query()->with('employee:id,status')->findOrFail($contract->id);
    $worker = ContractPdf::data($partial)['worker'];

    expect($worker['address'])->toContain('CALLE 10 # 5-20')
        ->and($worker['phone'])->toBe('3001234567')
        ->and($worker['birth_place'])->toBe('CERETÉ')
        ->and($worker['birth_date'])->toBe('15 de ABRIL de 1990')
        ->and($worker['expedition_place'])->toBe('Lorica');
});

it('no reactiva un empleado cuyo correo institucional ya es de otro empleado activo (reingreso)', function (): void {
    $returning = Employee::factory()->inactive()->create(['institutional_email' => 'farmacia.centro@empresa.test']);
    Employee::factory()->create(['institutional_email' => 'Farmacia.Centro@empresa.test']);
    $user = userWith(['employees-read', 'employees-toggle']);

    expect($user->can('toggle', $returning))->toBeFalse();

    Livewire::actingAs($user)->test('humanresources::pages.employee-index')
        ->set('selected', [$returning->id])->call('toggleSelected');

    expect($returning->fresh()->status)->toBe(Status::Inactive);

    // Con el correo institucional cambiado (o quitado) el reingreso sí se activa.
    $returning->update(['institutional_email' => null]);

    expect($user->can('toggle', $returning->fresh()))->toBeTrue();
});

it('propone en el término fijo las funciones del cargo, las deja ajustar y las imprime en el PDF', function (): void {
    $employee = Employee::factory()->create();
    $employee->position->update(['functions' => "1. Hacer seguimiento a pedidos.\n2. Generar órdenes de compra."]);

    $component = fillContract(Livewire::actingAs(contractUser())->test(ContractFormModal::class)->call('openCreate', $employee->id), $employee)
        ->assertSet('form.functions', "1. Hacer seguimiento a pedidos.\n2. Generar órdenes de compra.")
        ->set('form.contract_type', ContractType::FixedTerm->value)
        ->set('form.end_date', '2026-08-31')->set('form.probation_days', '30')
        ->set('form.functions', "1. Hacer seguimiento a pedidos.\n2. Atender proveedores.")
        ->call('save')->assertHasNoErrors();

    $contract = Contract::query()->sole();
    $html = view($contract->contract_type->template(), ContractPdf::data($contract))->render();

    expect($contract->functions)->toBe("1. Hacer seguimiento a pedidos.\n2. Atender proveedores.")
        ->and($html)->toContain('LABORES PARA LAS CUALES HA SIDO')
        ->toContain('1. Hacer seguimiento a pedidos. 2. Atender proveedores.')
        ->toContain('FECHA DE TERMINACIÓN DE LABORES');

    // Los demás tipos no guardan funciones.
    $other = Contract::factory()->create(['contract_type' => ContractType::Indefinite, 'functions' => null]);
    expect(view($other->contract_type->template(), ContractPdf::data($other))->render())->not->toContain('LABORES PARA LAS CUALES');
});

it('imprime la labor contratada como la escribe el usuario, con su verbo', function (): void {
    $contract = Contract::factory()->create(['contract_type' => ContractType::WorkLabor, 'job' => 'duren las vacaciones del funcionario Pedro Prueba']);

    expect(view($contract->contract_type->template(), ContractPdf::data($contract))->render())
        ->toContain('DURANTE EL TIEMPO QUE DUREN LAS VACACIONES DEL FUNCIONARIO PEDRO PRUEBA')
        ->toContain('por el término que duren las vacaciones del funcionario Pedro Prueba.');
});
