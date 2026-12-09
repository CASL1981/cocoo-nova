<?php

use App\Actions\Providers\SaveProviderVersion;
use App\Enums\ProviderScope;
use App\Enums\Status;
use App\Livewire\Providers\ProviderFormModal;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use Database\Seeders\CharacteristicOptionSeeder;
use Database\Seeders\ProcessSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Administrative\App\Actions\SaveEvaluationCriterion;
use Modules\Administrative\App\Enums\ProviderImpact;
use Modules\Administrative\App\Enums\SupplyType;
use Modules\Administrative\App\Imports\EvaluationCriterionImporter;
use Modules\Administrative\App\Livewire\EvaluationCriteria\EvaluationCriterionFormModal;
use Modules\Administrative\App\Models\EvaluationCriterion;

// Criterios de evaluación de proveedores (FO-400-37 v4) y criterio obligatorio del proveedor administrativo (2026-12-04).
beforeEach(function (): void {
    $this->seed([ProcessSeeder::class, CharacteristicOptionSeeder::class]);
});

it('lista los criterios con su impacto y puntaje', function (): void {
    EvaluationCriterion::factory()->create(['description' => 'Fumigación', 'supply_type' => 'service', 'impact' => 'high']);

    $this->actingAs(userWith('provider-evaluation-criteria-read'))
        ->get(route('provider-evaluation-criteria.index'))
        ->assertOk()
        ->assertSee('Criterios de evaluación')
        ->assertSee('Fumigación')
        ->assertSee('Alto · 2');
});

it('exige el permiso de lectura', function (): void {
    $this->actingAs(userWith())->get(route('provider-evaluation-criteria.index'))->assertForbidden();
});

it('crea y edita un criterio con el seguimiento de Características', function (): void {
    Livewire::actingAs(userWith(['provider-evaluation-criteria-read', 'provider-evaluation-criteria-create', 'provider-evaluation-criteria-update']))
        ->test(EvaluationCriterionFormModal::class)
        ->call('openCreate')
        ->set('form.supply_type', 'service')
        ->set('form.description', '  Vigilancia   privada ')
        ->set('form.impact', 'high')
        ->set('form.follow_up', 'Inventado')
        ->call('save')
        ->assertHasErrors('form.follow_up')
        ->set('form.follow_up', 'Evaluación inicial y reevaluación')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('evaluation-criterion-saved');

    $criterion = EvaluationCriterion::sole();
    expect($criterion->description)->toBe('Vigilancia privada')
        ->and($criterion->supply_type)->toBe(SupplyType::Service)
        ->and($criterion->impact->score())->toBe(2)
        ->and($criterion->status)->toBe(Status::Active);

    Livewire::actingAs(userWith(['provider-evaluation-criteria-read', 'provider-evaluation-criteria-update']))
        ->test(EvaluationCriterionFormModal::class)
        ->call('openEdit', $criterion->id)
        ->assertSet('form.description', 'Vigilancia privada')
        ->set('form.impact', 'medium')
        ->call('save')
        ->assertHasNoErrors();

    expect($criterion->fresh()->impact)->toBe(ProviderImpact::Medium);
});

it('no repite la descripción, sin distinguir mayúsculas e incluidos los eliminados', function (): void {
    EvaluationCriterion::factory()->create(['description' => 'Hospedaje'])->delete();

    expect(fn () => app(SaveEvaluationCriterion::class)->execute([
        'supply_type' => 'service', 'description' => 'HOSPEDAJE', 'impact' => 'low', 'follow_up' => 'Evaluación inicial y reevaluación',
    ]))->toThrow(ValidationException::class, 'Ya existe un criterio con esta descripción');
});

it('no elimina un criterio asignado a un proveedor', function (): void {
    $used = EvaluationCriterion::factory()->create();
    $free = EvaluationCriterion::factory()->create();
    ProviderLinkage::factory()->scope(ProviderScope::Administrative)->active()->create(['evaluation_criterion_id' => $used->id]);
    $user = userWith(['provider-evaluation-criteria-delete']);

    expect($user->can('delete', $used))->toBeFalse()
        ->and($user->can('delete', $free))->toBeTrue();
});

it('importa criterios por etiqueta y actualiza por descripción', function (): void {
    $importer = new EvaluationCriterionImporter;
    $row = $importer->prepare(['supply_type' => 'Bien', 'description' => 'Suministro de dotación', 'impact' => 'bajo',
        'follow_up' => 'evaluación inicial y reevaluación', 'status' => 'Activo']);

    expect($row)->toMatchArray(['supply_type' => 'good', 'impact' => 'low', 'follow_up' => 'Evaluación inicial y reevaluación', 'status' => 'active']);

    $importer->save($row, null);
    $criterion = EvaluationCriterion::sole();
    $importer->save([...$row, 'impact' => 'high'], $criterion);

    expect($criterion->fresh()->impact)->toBe(ProviderImpact::High);
});

it('el proveedor administrativo nuevo con FO-300-01 exige su criterio; el comercial no lo pide', function (): void {
    Livewire::actingAs(userWith(['administrative-providers-read', 'administrative-providers-create']))
        ->test(ProviderFormModal::class, ['scope' => 'administrative'])
        ->call('openCreate')
        ->assertSee('Criterio de evaluación (FO-400-37)');

    Livewire::actingAs(userWith(['commercial-providers-read', 'commercial-providers-create']))
        ->test(ProviderFormModal::class, ['scope' => 'commercial'])
        ->call('openCreate')
        ->assertDontSee('Criterio de evaluación (FO-400-37)');

    expect(fn () => app(SaveProviderVersion::class)->execute(['identification' => '900111222'], [], ProviderScope::Administrative))
        ->toThrow(ValidationException::class, 'Elige el criterio de evaluación del proveedor (FO-400-37).');

    $inactive = EvaluationCriterion::factory()->create(['status' => Status::Inactive]);
    expect(fn () => EvaluationCriterion::ensureFor(ProviderScope::Administrative, $inactive->id))->toThrow(ValidationException::class)
        ->and(EvaluationCriterion::ensureFor(ProviderScope::Administrative, $inactive->id, keepId: $inactive->id))->toBe($inactive->id)
        ->and(EvaluationCriterion::ensureFor(ProviderScope::Commercial, null))->toBeNull();
});

it('asigna el criterio en Condiciones del detalle y lo muestra en el listado', function (): void {
    $criterion = EvaluationCriterion::factory()->create(['description' => 'Litografía', 'impact' => 'medium']);
    $provider = Provider::factory()->create(['name' => 'IMPRESOS DEL SINÚ']);
    $linkage = ProviderLinkage::factory()->scope(ProviderScope::Administrative)->active()->create(['provider_id' => $provider->id]);
    $user = userWith(['administrative-providers-read', 'administrative-providers-update']);

    Livewire::actingAs($user)->test('administrative::pages.administrative-provider-index')
        ->assertSee('Criterio de evaluación')
        ->assertSee('Sin criterio');

    Livewire::actingAs($user)->test('administrative::pages.administrative-provider-show', ['linkage' => $linkage])
        ->assertSeeHtml('id="provider-criterion-missing"')
        ->call('openTerms')
        ->assertSet('termsForm.requiresCriterion', true)
        ->call('saveTerms')
        ->assertHasErrors('termsForm.evaluation_criterion_id')
        ->set('termsForm.evaluation_criterion_id', $criterion->id)
        ->call('saveTerms')
        ->assertHasNoErrors()
        ->assertSee('Litografía');

    expect($linkage->fresh()->evaluation_criterion_id)->toBe($criterion->id);

    Livewire::actingAs($user)->test('administrative::pages.administrative-provider-index')
        ->assertSee('Litografía')
        ->set('filterCriterion', 'sin')
        ->assertDontSee('IMPRESOS DEL SINÚ');
});
