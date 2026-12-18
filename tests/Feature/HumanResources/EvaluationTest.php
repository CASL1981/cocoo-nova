<?php

use Livewire\Livewire;
use Modules\HumanResources\App\Livewire\Resume\EvaluationFormModal;
use Modules\HumanResources\App\Livewire\Resume\EvaluationList;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\Evaluation;
use Modules\HumanResources\App\Models\EvaluationLevel;
use Modules\HumanResources\Database\Seeders\EvaluationLevelSeeder;

beforeEach(function (): void {
    $this->seed(EvaluationLevelSeeder::class);
    $this->employee = Employee::factory()->create();
});

/** Usuario con la hoja de vida (lectura) y todos los permisos de evaluaciones. */
function evaluationUser(): object
{
    return userWith(['employees-read', 'employee-evaluations-read', 'employee-evaluations-create', 'employee-evaluations-update',
        'employee-evaluations-delete', 'employee-evaluations-reverse']);
}

it('interpreta con los niveles iniciales en sus bordes', function (string $result, string $expected): void {
    expect(EvaluationLevel::forResult($result)?->name)->toBe($expected);
})->with([
    ['1.00', 'Crítica'],
    ['2.99', 'Crítica'],
    ['3.00', 'Aceptable'],
    ['4.00', 'Aceptable'],
    ['4.01', 'Satisfactorio'],
    ['5.00', 'Satisfactorio'],
]);

it('muestra la pestaña Evaluaciones solo con su permiso', function (): void {
    $this->actingAs(userWith('employees-read'))->get(route('employees.show', $this->employee))
        ->assertOk()->assertDontSee('employee-tab-evaluations', false);

    $this->actingAs(evaluationUser())->get(route('employees.show', [$this->employee, 'tab' => 'evaluations']))
        ->assertOk()->assertSee('employee-tab-evaluations', false);

    Livewire::actingAs(userWith('employees-read'))->test(EvaluationList::class, ['employeeId' => $this->employee->id])->assertForbidden();
});

it('agrega una evaluación con dos decimales y la interpretación de su nivel', function (): void {
    $component = Livewire::actingAs(evaluationUser())->test(EvaluationFormModal::class, ['employeeId' => $this->employee->id])
        ->call('openCreate')
        ->set('form.type', 'annual')->set('form.period_start', '2025-01-01')->set('form.period_end', '2024-12-31')
        ->set('form.evaluated_on', now()->addDay()->format('Y-m-d'))->set('form.result', '5.5')
        ->call('save')->assertHasErrors(['form.period_end', 'form.evaluated_on', 'form.result']);

    $component->set('form.result', '3.755')->call('save')->assertHasErrors('form.result');

    $component->set('form.period_end', '2025-12-31')->set('form.evaluated_on', '2026-01-20')->set('form.result', '4.12')
        ->assertSee('Satisfactorio')
        ->call('save')->assertHasNoErrors();

    $evaluation = Evaluation::query()->sole();
    expect($evaluation->result)->toBe('4.12')->and($evaluation->interpretation)->toBe('Satisfactorio')
        ->and($evaluation->interpretation_color->value)->toBe('success');

    // Al editar el resultado se reinterpreta con los niveles vigentes.
    Livewire::actingAs(evaluationUser())->test(EvaluationFormModal::class, ['employeeId' => $this->employee->id])
        ->call('openEdit', $evaluation->id)->set('form.result', '2.99')->call('save')->assertHasNoErrors();

    expect($evaluation->fresh()->interpretation)->toBe('Crítica');
});

it('conserva la interpretación guardada cuando cambian los niveles', function (): void {
    $evaluation = Evaluation::factory()->for($this->employee)->create(['result' => '3.50', 'interpretation' => 'Aceptable']);

    EvaluationLevel::query()->where('name', 'Aceptable')->update(['name' => 'En desarrollo']);

    expect($evaluation->fresh()->interpretation)->toBe('Aceptable');
});

it('no guarda una evaluación cuyo resultado no cubre ningún nivel', function (): void {
    EvaluationLevel::query()->where('name', 'Aceptable')->update(['status' => 'inactive']);

    Livewire::actingAs(evaluationUser())->test(EvaluationFormModal::class, ['employeeId' => $this->employee->id])
        ->call('openCreate')
        ->set('form.type', 'annual')->set('form.period_start', '2025-01-01')->set('form.period_end', '2025-12-31')
        ->set('form.evaluated_on', '2026-01-20')->set('form.result', '3.50')
        ->assertSee('Ningún nivel cubre este resultado')
        ->call('save')->assertHasErrors('form.result');

    expect(Evaluation::query()->count())->toBe(0);
});

it('no modifica las evaluaciones de un empleado inactivo', function (): void {
    $evaluation = Evaluation::factory()->for($this->employee)->create();
    $this->employee->update(['status' => 'inactive']);

    Livewire::actingAs(evaluationUser())->test(EvaluationFormModal::class, ['employeeId' => $this->employee->id])
        ->call('openCreate')->assertForbidden();

    Livewire::actingAs(evaluationUser())->test(EvaluationFormModal::class, ['employeeId' => $this->employee->id])
        ->call('openEdit', $evaluation->id)->assertForbidden();
});

it('lista y exporta solo las evaluaciones del empleado, con el filtro de interpretación', function (): void {
    Evaluation::factory()->for($this->employee)->create(['result' => '4.50', 'interpretation' => 'Satisfactorio', 'evaluated_on' => '2025-01-15']);
    Evaluation::factory()->for($this->employee)->create(['result' => '2.00', 'interpretation' => 'Crítica', 'evaluated_on' => '2024-01-15']);
    Evaluation::factory()->for(Employee::factory())->create(['result' => '4.80', 'interpretation' => 'Satisfactorio', 'evaluated_on' => '2023-03-03']);

    Livewire::actingAs(evaluationUser())->test(EvaluationList::class, ['employeeId' => $this->employee->id])
        ->assertSee('15/01/2025')->assertSee('15/01/2024')->assertDontSee('03/03/2023')
        ->set('filterInterpretation', 'Satisfactorio')
        ->assertSee('15/01/2025')->assertDontSee('15/01/2024')->assertDontSee('03/03/2023')
        ->call('export', 'xlsx')->assertFileDownloaded();
});
