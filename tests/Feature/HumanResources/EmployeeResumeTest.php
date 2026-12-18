<?php

use App\Models\GeographicLocation;
use Livewire\Livewire;
use Modules\HumanResources\App\Livewire\Resume\AcademicRecordFormModal;
use Modules\HumanResources\App\Livewire\Resume\EmployeeDemographicsPanel;
use Modules\HumanResources\App\Livewire\Resume\FamilyMemberFormModal;
use Modules\HumanResources\App\Livewire\Resume\FamilyMemberList;
use Modules\HumanResources\App\Livewire\Resume\WorkExperienceFormModal;
use Modules\HumanResources\App\Livewire\Resume\WorkExperienceList;
use Modules\HumanResources\App\Models\AcademicRecord;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\FamilyMember;
use Modules\HumanResources\App\Models\WorkExperience;
use Modules\HumanResources\Database\Seeders\HrCatalogSeeder;

beforeEach(function (): void {
    $this->seed(HrCatalogSeeder::class);
    $this->employee = Employee::factory()->create();
});

/** Usuario con los permisos de la hoja de vida; con $sensitive también ve los datos sensibles. */
function resumeUser(bool $sensitive = false): object
{
    return userWith(['employees-read', 'employees-create', 'employees-update', 'employees-delete', 'employees-reverse',
        ...($sensitive ? ['employees-process'] : [])]);
}

it('abre la hoja de vida con permiso de lectura y oculta los datos demográficos sin el sensible', function (): void {
    $this->actingAs(userWith('employees-read'))->get(route('employees.show', $this->employee))
        ->assertOk()->assertSee($this->employee->fullName())->assertSee('Grupo familiar')->assertDontSee('Datos demográficos');

    $this->actingAs(resumeUser(true))->get(route('employees.show', $this->employee))->assertSee('Datos demográficos');
    $this->actingAs(userWith('users-read'))->get(route('employees.show', $this->employee))->assertForbidden();
});

it('agrega un familiar y no repite identificación ni nombre en el mismo empleado', function (): void {
    $user = resumeUser();

    Livewire::actingAs($user)->test(FamilyMemberFormModal::class, ['employeeId' => $this->employee->id])
        ->call('openCreate')
        ->set('form.name', 'laura  ruiz')->set('form.kinship', 'Hijo(a)')->set('form.birth_date', '2015-03-02')
        ->set('form.document_type', 'TI')->set('form.identification', '1.098.765')
        ->call('save')->assertHasNoErrors()->assertDispatched('family-member-saved');

    expect(FamilyMember::query()->sole())->name->toBe('LAURA RUIZ')->identification->toBe('1098765');

    Livewire::actingAs($user)->test(FamilyMemberFormModal::class, ['employeeId' => $this->employee->id])
        ->call('openCreate')
        ->set('form.name', 'Laura Ruiz')->set('form.kinship', 'Hijo(a)')->set('form.birth_date', '2015-03-02')
        ->call('save')->assertHasErrors('form.name');

    // Otro empleado sí puede tener un familiar con el mismo nombre.
    $other = Employee::factory()->create();
    Livewire::actingAs($user)->test(FamilyMemberFormModal::class, ['employeeId' => $other->id])
        ->call('openCreate')
        ->set('form.name', 'Laura Ruiz')->set('form.kinship', 'Madre')->set('form.birth_date', '1970-03-02')
        ->call('save')->assertHasNoErrors();
});

it('un familiar eliminado no bloquea el nombre, pero no se restaura si quedaría repetido', function (): void {
    $deleted = FamilyMember::factory()->for($this->employee)->create(['name' => 'PEDRO GIL']);
    $deleted->delete();
    $active = FamilyMember::factory()->for($this->employee)->create(['name' => 'PEDRO GIL', 'identification' => null]);

    expect($active->exists)->toBeTrue()
        ->and(resumeUser()->can('restore', $deleted->fresh()))->toBeFalse();
});

it('la hoja de vida de un empleado inactivo solo se consulta', function (): void {
    $this->employee->update(['status' => 'inactive']);
    $member = FamilyMember::factory()->for($this->employee)->create();
    $user = resumeUser();

    Livewire::actingAs($user)->test(FamilyMemberFormModal::class, ['employeeId' => $this->employee->id])
        ->call('openCreate')->assertForbidden();

    Livewire::actingAs($user)->test(FamilyMemberList::class, ['employeeId' => $this->employee->id])
        ->assertSee('solo se puede consultar')
        ->set('selected', [$member->id])->call('deleteSelected');

    expect($member->fresh()->trashed())->toBeFalse();
});

it('la enfermedad del familiar es dato sensible: no se ve ni se borra sin permiso', function (): void {
    $member = FamilyMember::factory()->for($this->employee)->create(['illness' => 'Asma']);

    Livewire::actingAs(resumeUser())->test(FamilyMemberList::class, ['employeeId' => $this->employee->id])
        ->assertDontSee('Asma')->assertDontSee('Enfermedad');
    Livewire::actingAs(resumeUser(true))->test(FamilyMemberList::class, ['employeeId' => $this->employee->id])
        ->assertSee('Asma');

    Livewire::actingAs(resumeUser())->test(FamilyMemberFormModal::class, ['employeeId' => $this->employee->id])
        ->call('openEdit', $member->id)->set('form.occupation', 'Docente')->call('save')->assertHasNoErrors();

    expect($member->fresh())->occupation->toBe('Docente')->illness->toBe('Asma');
});

it('cada pestaña muestra y exporta solo las líneas de su empleado, también al filtrar', function (): void {
    FamilyMember::factory()->for($this->employee)->create(['name' => 'ANA MORA']);
    FamilyMember::factory()->for(Employee::factory())->create(['name' => 'ANA PEREZ']);

    Livewire::actingAs(resumeUser())->test(FamilyMemberList::class, ['employeeId' => $this->employee->id])
        ->set('filterName', 'ANA')
        ->assertSee('ANA MORA')->assertDontSee('ANA PEREZ')
        ->call('export', 'xlsx')->assertFileDownloaded();
});

it('valida las fechas de la experiencia y protege el salario', function (): void {
    $component = Livewire::actingAs(resumeUser(true))->test(WorkExperienceFormModal::class, ['employeeId' => $this->employee->id])
        ->call('openCreate')
        ->set('form.company', 'Droguería Ejemplo')->set('form.nature', 'private')->set('form.position', 'Auxiliar')
        ->set('form.start_date', '2020-05-01')->set('form.end_date', '2019-01-01')
        ->call('save')->assertHasErrors('form.end_date');

    $component->set('form.end_date', '2022-07-31')->set('form.salary', '1500000.40')->call('save')->assertHasNoErrors();

    $experience = WorkExperience::query()->sole();
    expect($experience->salary)->toBe(1500000)->and($experience->serviceTime())->toBe('2 años y 2 meses');

    Livewire::actingAs(resumeUser())->test(WorkExperienceList::class, ['employeeId' => $this->employee->id])
        ->assertDontSee('1.500.000');
});

it('elige la ciudad por departamento y el tipo de contrato de su característica', function (): void {
    $colombia = GeographicLocation::factory()->create(['code' => GeographicLocation::COLOMBIA_CODE, 'name' => 'Colombia']);
    $cordoba = GeographicLocation::factory()->department($colombia)->create(['name' => 'Córdoba']);
    $monteria = GeographicLocation::factory()->city($cordoba)->create(['name' => 'Montería']);
    $otherCity = GeographicLocation::factory()->city()->create();

    $component = Livewire::actingAs(resumeUser())->test(WorkExperienceFormModal::class, ['employeeId' => $this->employee->id])
        ->call('openCreate')
        ->set('form.company', 'Droguería Ejemplo')->set('form.nature', 'private')->set('form.position', 'Auxiliar')
        ->set('form.start_date', '2020-05-01')
        ->set('form.contract_type', 'Contrato inventado')
        ->set('form.department_id', (string) $cordoba->id)->set('form.municipality_id', (string) $otherCity->id)
        ->call('save')->assertHasErrors(['form.contract_type', 'form.municipality_id']);

    $component->set('form.contract_type', 'Término fijo')->set('form.municipality_id', (string) $monteria->id)
        ->call('save')->assertHasNoErrors();

    $experience = WorkExperience::query()->sole();
    expect($experience->contract_type)->toBe('Término fijo')
        ->and($experience->municipality_id)->toBe($monteria->id)
        ->and($experience->placeLabel())->toBe('Montería (Córdoba)');

    // Al editar se recupera el departamento y cambiarlo limpia la ciudad.
    Livewire::actingAs(resumeUser())->test(WorkExperienceFormModal::class, ['employeeId' => $this->employee->id])
        ->call('openEdit', $experience->id)
        ->assertSet('form.department_id', (string) $cordoba->id)
        ->set('form.department_id', (string) $otherCity->parent_id)
        ->assertSet('form.municipality_id', '');
});

it('exige la fecha de grado y no la acepta futura', function (): void {
    $component = Livewire::actingAs(resumeUser())->test(AcademicRecordFormModal::class, ['employeeId' => $this->employee->id])
        ->call('openCreate')
        ->set('form.education_level', 'Profesional')->set('form.institution', 'Universidad de Ejemplo')
        ->set('form.graduated', true)
        ->call('save')->assertHasErrors('form.completion_date');

    $component->set('form.completion_date', now()->addDay()->format('Y-m-d'))->call('save')->assertHasErrors('form.completion_date');
    $component->set('form.completion_date', '2018-12-01')->call('save')->assertHasNoErrors();

    expect(AcademicRecord::query()->sole()->graduated)->toBeTrue();
});

it('los datos demográficos exigen el permiso sensible y solo aceptan grupos de la lista', function (): void {
    Livewire::actingAs(resumeUser())->test(EmployeeDemographicsPanel::class, ['employeeId' => $this->employee->id])->assertForbidden();

    $panel = Livewire::actingAs(resumeUser(true))->test(EmployeeDemographicsPanel::class, ['employeeId' => $this->employee->id])
        ->set('isPep', true)->set('populationGroups', ['Persona con discapacidad'])
        ->call('save')->assertDispatched('toast', type: 'success');

    expect($this->employee->fresh())->is_pep->toBeTrue()->population_groups->toBe(['Persona con discapacidad']);

    $panel->set('populationGroups', ['Grupo inventado'])->call('save')->assertDispatched('toast', type: 'error');
    expect($this->employee->fresh()->population_groups)->toBe(['Persona con discapacidad']);
});

it('desde Empleados abre la hoja de vida del seleccionado', function (): void {
    Livewire::actingAs(actingAsAdmin())->test('humanresources::pages.employee-index')
        ->set('selected', [$this->employee->id])
        ->call('openResume')
        ->assertRedirect(route('employees.show', $this->employee));
});
