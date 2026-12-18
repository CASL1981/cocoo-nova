<?php

use Livewire\Livewire;
use Modules\HumanResources\App\Livewire\EvaluationLevels\EvaluationLevelFormModal;
use Modules\HumanResources\App\Models\EvaluationLevel;
use Modules\HumanResources\Database\Seeders\EvaluationLevelSeeder;

beforeEach(function (): void {
    $this->seed(EvaluationLevelSeeder::class);
});

/** Usuario con todos los permisos de Niveles de evaluación. */
function levelUser(): object
{
    return userWith(['evaluation-levels-read', 'evaluation-levels-create', 'evaluation-levels-update', 'evaluation-levels-delete',
        'evaluation-levels-toggle', 'evaluation-levels-reverse']);
}

it('abre la pantalla con su permiso de lectura', function (): void {
    $this->actingAs(userWith('evaluation-levels-read'))->get(route('evaluation-levels.index'))
        ->assertOk()->assertSee('Crítica')->assertSee('Satisfactorio');

    $this->actingAs(userWith('employees-read'))->get(route('evaluation-levels.index'))->assertForbidden();
});

it('agrega un nivel sin cruzar rangos de los niveles activos', function (): void {
    $component = Livewire::actingAs(levelUser())->test(EvaluationLevelFormModal::class)
        ->call('openCreate')
        ->set('form.name', 'Sobresaliente')->set('form.color', 'info')->set('form.min_result', '4.50')->set('form.max_result', '5.00')
        ->call('save')->assertHasErrors('form.min_result');

    // Liberar el rango: Satisfactorio queda de 4.01 a 4.49.
    EvaluationLevel::query()->where('name', 'Satisfactorio')->update(['max_result' => '4.49']);

    $component->call('save')->assertHasNoErrors();

    expect(EvaluationLevel::forResult('4.75')?->name)->toBe('Sobresaliente')
        ->and(EvaluationLevel::forResult('4.49')?->name)->toBe('Satisfactorio')
        ->and(EvaluationLevel::coverageGaps())->toBe([]);
});

it('valida nombre único, dos decimales y máximo mayor o igual al mínimo', function (): void {
    Livewire::actingAs(levelUser())->test(EvaluationLevelFormModal::class)
        ->call('openCreate')
        ->set('form.name', 'crítica')->set('form.min_result', '3.505')->set('form.max_result', '3.10')
        ->call('save')->assertHasErrors(['form.min_result', 'form.max_result']);

    EvaluationLevel::query()->update(['status' => 'inactive']);

    Livewire::actingAs(levelUser())->test(EvaluationLevelFormModal::class)
        ->call('openCreate')
        ->set('form.name', 'crítica')->set('form.min_result', '1.00')->set('form.max_result', '5.00')
        ->call('save')->assertHasErrors('form.name');
});

it('informa los rangos sin nivel e impide activar un nivel que se cruza', function (): void {
    $acceptable = EvaluationLevel::query()->where('name', 'Aceptable')->sole();
    $acceptable->toggleStatus();

    expect(EvaluationLevel::coverageGaps())->toBe(['3.00 – 4.00']);

    $this->actingAs(levelUser())->get(route('evaluation-levels.index'))->assertSee('3.00 – 4.00');

    EvaluationLevel::factory()->create(['name' => 'Medio', 'min_result' => '3.00', 'max_result' => '4.00']);

    expect(levelUser()->can('toggle', $acceptable->fresh()))->toBeFalse();
});
