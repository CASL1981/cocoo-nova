<?php

use App\Actions\Imports\ImportRows;
use App\Enums\ProviderScope;
use App\Enums\Status;
use App\Enums\UserStatus;
use App\Livewire\Users\UserFormModal;
use App\Models\GeographicLocation;
use App\Models\Process;
use App\Models\ServicePoint;
use App\Models\User;
use App\Notifications\Users\TemporaryPasswordAssigned;
use App\Settings\CompanySettings;
use App\Support\ProviderApprovalRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\HumanResources\App\Actions\EmployeeUserAccount;
use Modules\HumanResources\App\Actions\SaveHrCharacteristicOption;
use Modules\HumanResources\App\Enums\MilitaryCardClass;
use Modules\HumanResources\App\Imports\EmployeeImporter;
use Modules\HumanResources\App\Livewire\Employees\EmployeeFormModal;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use Modules\HumanResources\App\Models\UserAssignment;
use Modules\HumanResources\App\Support\NoveltyEntryPdf;
use Modules\HumanResources\Database\Seeders\HrCatalogSeeder;

beforeEach(function (): void {
    $this->seed(HrCatalogSeeder::class);
    $this->position = HrCharacteristicOption::factory()->position()->create(['name' => 'Auxiliar de Pruebas']);
    $this->point = ServicePoint::factory()->create();
    $this->city = GeographicLocation::factory()->city()->create();
});

/** Llena el formulario del modal con datos válidos ficticios. */
function fillEmployeeForm(object $component, object $test, array $overrides = []): object
{
    $values = array_merge([
        'form.document_type' => 'CC', 'form.identification' => '1067554433', 'form.first_name' => 'valentina',
        'form.last_name' => 'mejía castro', 'form.email' => 'Valentina@Correo.test', 'form.mobile_phone' => '3001234567',
        'form.emergency_phone' => '3107654321', 'form.residence_department_id' => (string) $test->city->parent_id,
        'form.residence_municipality_id' => (string) $test->city->id, 'form.address' => 'Calle 1 # 2-3',
        'form.housing_type' => 'Familiar', 'form.stratum' => '2', 'form.gender' => 'F', 'form.birth_date' => '1995-04-12',
        'form.blood_type' => 'O+', 'form.marital_status' => 'Soltero(a)', 'form.children_count' => '1',
        'form.position_id' => (string) $test->position->id, 'form.service_point_id' => (string) $test->point->id,
    ], $overrides);

    foreach ($values as $property => $value) {
        $component->set($property, $value);
    }

    return $component;
}

function employeeCsv(array $rows): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'emp').'.csv';
    $handle = fopen($path, 'w');
    foreach ($rows as $row) {
        fputcsv($handle, $row, ',', '"', '');
    }
    fclose($handle);

    return new UploadedFile($path, 'empleados.csv', 'text/csv', null, true);
}

it('muestra el listado solo con el permiso de lectura y por defecto los activos', function (): void {
    Employee::factory()->create(['first_name' => 'ACTIVA', 'last_name' => 'PRUEBA']);
    Employee::factory()->inactive()->create(['first_name' => 'RETIRADA', 'last_name' => 'PRUEBA']);

    $this->actingAs(userWith('employees-read'))->get(route('employees.index'))
        ->assertOk()->assertSee('ACTIVA')->assertDontSee('RETIRADA');

    $this->actingAs(userWith())->get(route('employees.index'))->assertForbidden();
});

it('crea un empleado y lo enlaza con el usuario de la misma identificación', function (): void {
    $user = User::factory()->create(['identification' => '1067554433']);

    fillEmployeeForm(Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)->call('openCreate'), $this)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('employee-saved');

    $employee = Employee::where('identification', '1067554433')->firstOrFail();

    expect($employee->first_name)->toBe('VALENTINA')
        ->and($employee->last_name)->toBe('MEJÍA CASTRO')
        ->and($employee->email)->toBe('valentina@correo.test')
        ->and($employee->status)->toBe(Status::Active)
        ->and($employee->user_id)->toBe($user->id)
        ->and($user->fresh()->positionName())->toBe('Auxiliar de Pruebas');
});

it('exige los datos personales en el formulario', function (): void {
    Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)
        ->call('openCreate')
        ->call('save')
        ->assertHasErrors(['form.identification', 'form.email', 'form.residence_municipality_id', 'form.birth_date',
            'form.blood_type', 'form.housing_type', 'form.position_id', 'form.service_point_id']);
});

it('no repite identificación ni correo, aunque el empleado esté eliminado', function (): void {
    Employee::factory()->create(['identification' => '1067554433'])->delete();
    Employee::factory()->create(['email' => 'otro@correo.test']);

    fillEmployeeForm(Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)->call('openCreate'), $this)
        ->call('save')
        ->assertHasErrors('form.identification');

    fillEmployeeForm(Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)->call('openCreate'), $this,
        ['form.identification' => '1067554400', 'form.email' => 'OTRO@correo.test'])
        ->call('save')
        ->assertHasErrors('form.email');
});

it('rechaza una ciudad que no es del departamento elegido y un cargo inactivo', function (): void {
    $otherCity = GeographicLocation::factory()->city()->create();
    $inactive = HrCharacteristicOption::factory()->position()->create(['status' => Status::Inactive]);

    fillEmployeeForm(Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)->call('openCreate'), $this,
        ['form.residence_municipality_id' => (string) $otherCity->id, 'form.position_id' => (string) $inactive->id])
        ->call('save')
        ->assertHasErrors('form.residence_municipality_id');

    fillEmployeeForm(Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)->call('openCreate'), $this,
        ['form.position_id' => (string) $inactive->id])
        ->call('save')
        ->assertHasErrors('form.position_id');
});

it('edita un empleado y conserva su cargo inactivo', function (): void {
    $employee = Employee::factory()->create();
    $employee->position->update(['status' => Status::Inactive]);

    Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)
        ->call('openEdit', $employee->id)
        ->assertSet('form.identification', $employee->identification)
        ->set('form.address', 'Carrera 9 # 8-7')
        ->call('save')
        ->assertHasNoErrors();

    expect($employee->fresh()->address)->toBe('Carrera 9 # 8-7');
});

it('autoriza crear y editar con sus permisos', function (): void {
    $employee = Employee::factory()->create();

    Livewire::actingAs(userWith('employees-read'))->test(EmployeeFormModal::class)->call('openCreate')->assertForbidden();
    Livewire::actingAs(userWith('employees-read'))->test(EmployeeFormModal::class)->call('openEdit', $employee->id)->assertForbidden();
});

it('no elimina empleados: solo se inactivan', function (): void {
    $employee = Employee::factory()->create();
    $admin = actingAsAdmin();

    expect($admin->can('delete', $employee))->toBeFalse()
        ->and($admin->can('toggle', $employee))->toBeTrue();

    $employee->toggleStatus();
    expect($employee->fresh()->status)->toBe(Status::Inactive);
});

it('los datos sensibles exigen el permiso de procesar', function (): void {
    expect(userWith('employees-read')->can('viewSensitive', Employee::class))->toBeFalse()
        ->and(userWith(['employees-read', 'employees-process'])->can('viewSensitive', Employee::class))->toBeTrue();
});

it('el cargo del usuario sale de su empleado', function (): void {
    $user = User::factory()->create();
    expect($user->positionId())->toBeNull();

    assignPosition($user, $this->position->id);
    $user = User::find($user->id);

    expect($user->positionId())->toBe($this->position->id)
        ->and($user->positionName())->toBe('Auxiliar de Pruebas');
});

it('un cargo con empleados no se elimina', function (): void {
    Employee::factory()->create(['position_id' => $this->position->id]);

    expect(actingAsAdmin()->can('delete', $this->position))->toBeFalse();
});

it('importa empleados con ciudad DANE, cargo por nombre y sede por código', function (): void {
    $this->city->update(['code' => '23660', 'name' => 'SAHAGÚN']);

    $result = app(ImportRows::class)->execute(new EmployeeImporter, employeeCsv([
        ['document_type', 'identification', 'first_name', 'last_name', 'email', 'residence_municipality', 'gender', 'blood_type',
            'housing_type', 'position', 'service_point', 'status'],
        ['CC', '1003112244', 'Andrés', 'Pérez', 'andres@correo.test', '23660 - SAHAGÚN', 'Masculino', 'A+', 'arrendada',
            'auxiliar de pruebas', $this->point->code, 'Inactivo'],
    ]));

    expect($result->errors)->toBe([]);

    $employee = Employee::where('identification', '1003112244')->firstOrFail();

    expect($employee->residence_municipality_id)->toBe($this->city->id)
        ->and($employee->housing_type)->toBe('Arrendada')
        ->and($employee->position_id)->toBe($this->position->id)
        ->and($employee->service_point_id)->toBe($this->point->id)
        ->and($employee->status)->toBe(Status::Inactive);
});

it('la importación limpia el correo, acepta la libreta Segunda y el cargo con anotación entre paréntesis', function (): void {
    $prepared = (new EmployeeImporter)->prepare([
        'email' => "\u{200B}ana@correo.test\n\nana@correo.test ",
        'military_card_class' => 'Segunda',
        'military_district' => 12,
        'position' => 'Auxiliar de Pruebas (crear el cargo)',
    ]);

    expect($prepared['email'])->toBe('ana@correo.test')
        ->and($prepared['military_card_class'])->toBe(MilitaryCardClass::Second->value)
        ->and($prepared['military_district'])->toBe('12')
        ->and($prepared['position'])->toBe($this->position->id);
});

it('la importación informa el cargo inexistente por fila', function (): void {
    $result = app(ImportRows::class)->execute(new EmployeeImporter, employeeCsv([
        ['document_type', 'identification', 'first_name', 'last_name', 'email', 'position', 'service_point'],
        ['CC', '1003112244', 'Andrés', 'Pérez', 'andres@correo.test', 'Cargo que no existe', $this->point->code],
    ]));

    expect($result->errors)->not->toBe([])
        ->and($result->errors[0])->toStartWith('Fila 2:');
});

it('el verificador por cargo usa el cargo del empleado', function (): void {
    $verifier = userWith('commercial-providers-process');
    app(CompanySettings::class)->fill(['provider_verifier_positions' => ['administrative' => [], 'commercial' => [$this->position->id]]])->save();
    $rules = app(ProviderApprovalRules::class);

    expect($rules->canVerifyByPosition($verifier, ProviderScope::Commercial))->toBeFalse();

    assignPosition($verifier, $this->position->id);

    expect($rules->canVerifyByPosition(User::find($verifier->id), ProviderScope::Commercial))->toBeTrue();
});

it('al editar el empleado actualiza su usuario y lo avisa', function (): void {
    $user = User::factory()->create(['email' => 'antes@correo.test']);
    $employee = Employee::factory()->forUser($user)->create();
    $otherPoint = ServicePoint::factory()->create();

    Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)
        ->call('openEdit', $employee->id)
        ->set('form.email', 'nuevo@correo.test')
        ->set('form.service_point_id', (string) $otherPoint->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast', fn (string $event, array $params): bool => str_starts_with($params['message'], 'Empleado actualizado. Se actualizaron los datos del usuario del sistema:')
            && str_contains($params['message'], 'correo de ingreso') && str_contains($params['message'], 'sede'));

    expect($user->fresh())->email->toBe('nuevo@correo.test')->service_point_id->toBe($otherPoint->id);
});

it('no usa como correo del empleado el de otro usuario', function (): void {
    User::factory()->create(['email' => 'ocupado@correo.test']);
    $employee = Employee::factory()->forUser(User::factory()->create())->create();

    Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)
        ->call('openEdit', $employee->id)
        ->set('form.email', 'ocupado@correo.test')
        ->call('save')
        ->assertHasErrors('form.email');
});

it('inactivar el empleado inactiva su usuario y reactivarlo no lo reactiva', function (): void {
    $user = User::factory()->create();
    $employee = Employee::factory()->forUser($user)->create();

    Livewire::actingAs(actingAsAdmin())->test('humanresources::pages.employee-index')
        ->set('selected', [$employee->id])
        ->call('toggleSelected')
        ->assertDispatched('toast', type: 'success', message: 'Se inactivó el usuario del sistema de 1 empleado(s) retirado(s).');

    expect($user->fresh()->status)->toBe(UserStatus::Inactive);

    $employee->fresh()->toggleStatus();
    expect($user->fresh()->status)->toBe(UserStatus::Inactive);
});

it('cambiar el proceso de un cargo actualiza el proceso de sus usuarios', function (): void {
    $user = User::factory()->create();
    Employee::factory()->forUser($user)->create(['position_id' => $this->position->id]);
    $process = Process::factory()->create();

    $synced = app(SaveHrCharacteristicOption::class);
    $synced->execute(['process_id' => $process->id], $this->position);

    expect($synced->syncedUsers())->toBe(1)
        ->and($user->fresh()->process_id)->toBe($process->id);
});

it('con correo institucional el usuario ingresa con él; sin él, con el personal', function (): void {
    $user = User::factory()->create(['email' => 'personal@correo.test']);
    $employee = Employee::factory()->forUser($user)->create(['email' => 'personal@correo.test', 'institutional_email' => null]);

    Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)
        ->call('openEdit', $employee->id)
        ->set('form.institutional_email', 'TalentoHumano@Empresa.test')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->email)->toBe('talentohumano@empresa.test')
        ->and($employee->fresh()->email)->toBe('personal@correo.test');
});

it('un correo institucional no lo tienen dos empleados activos', function (): void {
    Employee::factory()->create(['institutional_email' => 'talentohumano@empresa.test']);

    $component = fillEmployeeForm(Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)->call('openCreate'), $this,
        ['form.institutional_email' => 'talentohumano@empresa.test']);

    $component->call('save')->assertHasErrors('form.institutional_email');
});

it('traspasa al reemplazo, con confirmación, el usuario del correo institucional del retirado', function (): void {
    Notification::fake();
    $user = User::factory()->create(['email' => 'talentohumano@empresa.test', 'two_factor_secret' => 'secreto']);
    $retired = Employee::factory()->forUser($user)->create(['institutional_email' => 'talentohumano@empresa.test']);
    app(EmployeeUserAccount::class)->link($retired->fresh(), $user);
    $retired->fresh()->toggleStatus();
    $role = $user->fresh()->role_id;

    $component = fillEmployeeForm(Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)->call('openCreate'), $this,
        ['form.institutional_email' => 'talentohumano@empresa.test']);

    // Sin confirmar no guarda: pregunta.
    $component->call('save')->assertDispatched('employee-transfer-confirm');
    expect(Employee::query()->where('identification', '1067554433')->exists())->toBeFalse();

    $component->call('confirmTransfer')->assertHasNoErrors();

    $replacement = Employee::query()->where('identification', '1067554433')->firstOrFail();
    $user->refresh();

    expect($replacement->user_id)->toBe($user->id)
        ->and($retired->fresh()->user_id)->toBeNull()
        ->and($user)->name->toBe('VALENTINA')->identification->toBe('1067554433')->status->toBe(UserStatus::Active)
        ->must_change_password->toBeTrue()->two_factor_secret->toBeNull()->role_id->toBe($role)
        ->and(UserAssignment::query()->where('user_id', $user->id)->orderBy('id')->pluck('employee_id', 'reason')->all())
        ->toBe(['link' => $retired->id, 'transfer' => $replacement->id])
        ->and(UserAssignment::query()->where('employee_id', $retired->id)->value('ended_at'))->not->toBeNull();

    Notification::assertSentTo($user, TemporaryPasswordAssigned::class);
});

it('no traspasa el usuario de un empleado que sigue activo', function (): void {
    $user = User::factory()->create(['email' => 'talentohumano@empresa.test']);
    Employee::factory()->forUser($user)->create(['institutional_email' => null]);

    $component = fillEmployeeForm(Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)->call('openCreate'), $this,
        ['form.institutional_email' => 'talentohumano@empresa.test']);

    $component->call('save')->assertHasErrors('form.institutional_email')->assertNotDispatched('employee-transfer-confirm');
});

it('el usuario muestra sus titulares anteriores', function (): void {
    $user = User::factory()->create(['email' => 'talentohumano@empresa.test']);
    $retired = Employee::factory()->create(['first_name' => 'ANA', 'last_name' => 'RUIZ', 'institutional_email' => 'talentohumano@empresa.test']);
    app(EmployeeUserAccount::class)->link($retired, $user);
    $retired->fresh()->toggleStatus();
    $replacement = Employee::factory()->create();
    app(EmployeeUserAccount::class)->transfer($replacement, $user);

    $form = Livewire::actingAs(actingAsAdmin())->test(UserFormModal::class)->call('openEdit', $user->id)->instance()->form;

    expect($form->previousHolders())->toHaveCount(1)->and($form->previousHolders()[0]['name'])->toBe('ANA RUIZ');
});

it('guarda la foto del empleado en el disco privado, la cambia, la quita y la lleva a la novedad de ingreso', function (): void {
    Storage::fake('local');

    $component = fillEmployeeForm(Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)->call('openCreate'), $this)
        ->set('photo', UploadedFile::fake()->create('foto.pdf', 10, 'application/pdf'))
        ->call('save')->assertHasErrors('photo');

    $component->set('photo', UploadedFile::fake()->image('foto.jpg', 300, 400))->call('save')->assertHasNoErrors();

    $employee = Employee::where('identification', '1067554433')->firstOrFail();
    $first = $employee->photo_path;
    Storage::disk('local')->assertExists($first);
    expect($employee->photoDataUri())->toStartWith('data:image/');

    // Cambiarla borra el archivo anterior; editar sin foto nueva la conserva.
    Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)->call('openEdit', $employee->id)
        ->assertSet('photo', null)
        ->set('photo', UploadedFile::fake()->image('otra.png', 300, 400))->call('save')->assertHasNoErrors();
    Storage::disk('local')->assertMissing($first);
    $second = $employee->fresh()->photo_path;

    Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)->call('openEdit', $employee->id)->call('save');
    expect($employee->fresh()->photo_path)->toBe($second);

    // La novedad de ingreso la incrusta.
    $contract = Contract::factory()->create(['employee_id' => $employee->id]);
    expect(NoveltyEntryPdf::data($contract)['photo'])->toStartWith('data:image/');

    Livewire::actingAs(actingAsAdmin())->test(EmployeeFormModal::class)->call('openEdit', $employee->id)
        ->set('removePhoto', true)->call('save')->assertHasNoErrors();
    expect($employee->fresh()->photo_path)->toBeNull();
    Storage::disk('local')->assertMissing($second);
});
