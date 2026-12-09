<?php

use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Enums\Status;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use Database\Seeders\CharacteristicOptionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Administrative\App\Actions\ReevaluationWorkflow;
use Modules\Administrative\App\Actions\SaveReevaluationCriterion;
use Modules\Administrative\App\Enums\ReevaluationResult;
use Modules\Administrative\App\Enums\ReevaluationStatus;
use Modules\Administrative\App\Livewire\EvaluationCriteria\ReevaluationCriterionFormModal;
use Modules\Administrative\App\Models\EvaluationCriterion;
use Modules\Administrative\App\Models\Reevaluation;
use Modules\Administrative\App\Models\ReevaluationCriterion;
use Modules\Administrative\App\Support\ReevaluationPdf;

// Reevaluación de proveedores (FO-400-38 v4, decisiones del 2026-12-04): solo impacto Alto, una por año, solo informa.
beforeEach(function (): void {
    $this->travelTo('2026-07-31 10:00');
    $this->seed(CharacteristicOptionSeeder::class);

    // Los seis criterios del formato de OASIS: pesos 25, 25, 5, 25, 10, 10.
    foreach ([['Tiempo de entrega del producto', 25], ['Precio', 25], ['Condiciones de pago', 5], ['Calidad del producto', 25], ['Garantía', 10],
        ['Cumplimiento de los requisitos legales del SG-SST', 10]] as $index => [$name, $weight]) {
        ReevaluationCriterion::factory()->create(['sort_order' => $index + 1, 'name' => $name, 'weight' => $weight]);
    }

    $this->high = EvaluationCriterion::factory()->create(['description' => 'Proveedor del sistema de información', 'impact' => 'high', 'supply_type' => 'service']);
    $this->low = EvaluationCriterion::factory()->create(['description' => 'Agencia de viajes', 'impact' => 'low']);
    $this->linkage = ProviderLinkage::factory()->scope(ProviderScope::Administrative)->active()->create([
        'provider_id' => Provider::factory()->create(['name' => 'SISTEMAS DE PRUEBA SAS'])->id, 'evaluation_criterion_id' => $this->high->id,
    ]);
});

it('solo reevalúa proveedores administrativos activos de impacto alto, una vez por año', function (): void {
    $workflow = app(ReevaluationWorkflow::class);
    $lowLinkage = ProviderLinkage::factory()->scope(ProviderScope::Administrative)->active()->create(['evaluation_criterion_id' => $this->low->id]);
    $inactive = ProviderLinkage::factory()->scope(ProviderScope::Administrative)->create(['status' => ProviderLinkageStatus::Inactive, 'evaluation_criterion_id' => $this->high->id]);

    expect(Reevaluation::pendingLinkages(2026)->pluck('id')->all())->toBe([$this->linkage->id]);
    expect(fn () => $workflow->create($lowLinkage, '2026-07-31'))->toThrow(ValidationException::class, 'impacto Alto')
        ->and(fn () => $workflow->create($inactive, '2026-07-31'))->toThrow(ValidationException::class, 'impacto Alto');

    $reevaluation = $workflow->create($this->linkage, '2026-07-31');
    expect($reevaluation->year)->toBe(2026)
        ->and($reevaluation->supply_description)->toBe('Proveedor del sistema de información')
        ->and($reevaluation->items()->pluck('weight')->all())->toBe([25, 25, 5, 25, 10, 10])
        ->and(Reevaluation::pendingLinkages(2026))->toBeEmpty()
        // El aviso del listado lo sigue contando hasta finalizar, con el id de su Borrador.
        ->and(Reevaluation::pendingLinkages(2026, includeDrafts: true)->sole()->getAttribute('draft_reevaluation_id'))->toBe($reevaluation->id);

    expect(fn () => $workflow->create($this->linkage, '2026-03-01'))->toThrow(ValidationException::class, 'ya tiene la reevaluación de 2026');
});

it('exige que los criterios activos sumen 100', function (): void {
    ReevaluationCriterion::query()->where('name', 'Precio')->update(['status' => Status::Inactive]);

    expect(fn () => app(ReevaluationWorkflow::class)->create($this->linkage, '2026-07-31'))
        ->toThrow(ValidationException::class, 'suman 75: deben sumar 100');
});

it('califica como el formato de OASIS 2026 (73, Aprobado) y admite escalas intermedias', function (): void {
    $workflow = app(ReevaluationWorkflow::class);
    $reevaluation = $workflow->create($this->linkage, '2026-07-31');
    $items = $reevaluation->items()->get();

    expect(fn () => $workflow->finalize($reevaluation, null))->toThrow(ValidationException::class, 'Califica todos los criterios');
    expect(fn () => $workflow->score($reevaluation, $items[0]->id, 6))->toThrow(ValidationException::class, 'va de 1 a 5');

    foreach ([4, 4, 4, 3, 4, 3] as $index => $scale) {
        $workflow->score($reevaluation, $items[$index]->id, $scale);
    }

    $finalized = $workflow->finalize($reevaluation, actingAsAdmin());
    expect((float) $finalized->score)->toBe(73.0)
        ->and($finalized->result)->toBe(ReevaluationResult::Approved)
        ->and($finalized->status)->toBe(ReevaluationStatus::Finalized)
        ->and(Reevaluation::pendingLinkages($finalized->year, includeDrafts: true)->pluck('id'))->not->toContain($finalized->provider_linkage_id);

    // Finalizada no se modifica; al reabrir vuelve a Borrador sin calificación.
    expect(fn () => $workflow->score($finalized, $items[0]->id, 5))->toThrow(ValidationException::class, 'finalizada');
    expect($workflow->reopen($finalized)->status)->toBe(ReevaluationStatus::Draft);
});

it('clasifica el resultado por rangos', function (): void {
    expect(ReevaluationResult::for(71))->toBe(ReevaluationResult::Approved)
        ->and(ReevaluationResult::for(70))->toBe(ReevaluationResult::Conditional)
        ->and(ReevaluationResult::for(61))->toBe(ReevaluationResult::Conditional)
        ->and(ReevaluationResult::for(60))->toBe(ReevaluationResult::Suspended);
});

it('crea desde el listado, califica en el detalle, carga soportes, finaliza y descarga el PDF', function (): void {
    Storage::fake('local');
    $user = userWith(['provider-reevaluations-read', 'provider-reevaluations-create', 'provider-reevaluations-update', 'provider-reevaluations-process']);

    Livewire::actingAs($user)->test('administrative::pages.reevaluation-index')
        ->assertSeeHtml('id="reevaluations-pending"')
        ->assertSee('SISTEMAS DE PRUEBA SAS')
        ->call('openCreate', $this->linkage->id)
        ->assertSet('evaluatedOn', '2026-07-31')
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirect();

    $reevaluation = Reevaluation::sole();
    $items = $reevaluation->items()->get();
    $page = Livewire::actingAs($user)->test('administrative::pages.reevaluation-show', ['reevaluation' => $reevaluation]);

    foreach ($items as $item) {
        $page->call('score', $item->id, 5);
    }

    $page->assertSeeHtml('id="reevaluation-result"')->assertSee('Aprobado')
        ->set('documentDescription', 'Certificado ARL')
        ->set('documentFile', UploadedFile::fake()->create('arl.pdf', 100, 'application/pdf'))
        ->call('addDocument')
        ->assertHasNoErrors()
        ->assertSee('Certificado ARL')
        ->call('openHeader')
        ->set('header.observations', 'Cumple lo pactado.')
        ->call('saveHeader')
        ->assertHasNoErrors()
        ->call('finalize');

    expect($reevaluation->fresh()->status)->toBe(ReevaluationStatus::Finalized)
        ->and((float) $reevaluation->fresh()->score)->toBe(100.0)
        ->and($reevaluation->documents()->count())->toBe(1)
        ->and(ReevaluationPdf::render($reevaluation->fresh()))->toStartWith('%PDF');

    // Quien no tiene "reverse" no reabre; finalizada no se edita.
    Livewire::actingAs($user)->test('administrative::pages.reevaluation-show', ['reevaluation' => $reevaluation])
        ->call('reopen')->assertForbidden();
});

it('la ficha del proveedor muestra la última reevaluación', function (): void {
    $workflow = app(ReevaluationWorkflow::class);
    $reevaluation = $workflow->create($this->linkage, '2026-07-31');
    foreach ($reevaluation->items()->get() as $item) {
        $workflow->score($reevaluation, $item->id, 1);
    }
    $workflow->finalize($reevaluation, null);

    Livewire::actingAs(userWith(['administrative-providers-read', 'provider-reevaluations-read']))
        ->test('administrative::pages.administrative-provider-show', ['linkage' => $this->linkage])
        ->assertSee('Última reevaluación')
        ->assertSeeHtml('id="provider-reevaluation-result"')
        ->assertSee('Suspendido');
});

it('administra los criterios de reevaluación y avisa si los pesos no suman 100', function (): void {
    $user = userWith(['provider-evaluation-criteria-read', 'provider-evaluation-criteria-create']);

    Livewire::actingAs($user)->test(ReevaluationCriterionFormModal::class)
        ->call('openCreate')
        ->assertSet('form.sort_order', 7)
        ->set('form.name', 'Atención posventa')
        ->set('form.weight', 5)
        ->set('form.low_label', 'Mala')->set('form.mid_label', 'Buena')->set('form.high_label', 'Excelente')
        ->set('form.low_value', 4)->set('form.mid_value', 4)
        ->call('save')
        ->assertHasErrors('form.mid_value')
        ->set('form.low_value', 1)
        ->call('save')
        ->assertHasNoErrors();

    Livewire::actingAs($user)->test('administrative::pages.reevaluation-criterion-index')
        ->assertSee('Atención posventa')
        ->assertSee('suman')
        ->assertSee('105');

    // Un criterio usado en una reevaluación no se elimina (antes se inactiva el nuevo para volver a sumar 100).
    ReevaluationCriterion::query()->where('name', 'Atención posventa')->update(['status' => Status::Inactive]);
    app(ReevaluationWorkflow::class)->create($this->linkage, '2026-07-31');
    expect(userWith('provider-evaluation-criteria-delete')->can('delete', ReevaluationCriterion::query()->where('name', 'Precio')->sole()))->toBeFalse();
});

it('describe las escalas intermedias y las copia a la reevaluación', function (): void {
    $user = userWith(['provider-evaluation-criteria-read', 'provider-evaluation-criteria-update']);
    $criterion = ReevaluationCriterion::query()->where('name', 'Precio')->sole();

    // Con la escala 1, 4 y 5 el formulario ofrece descripción para el 2 y el 3; las vacías no se guardan.
    Livewire::actingAs($user)->test(ReevaluationCriterionFormModal::class)
        ->call('openEdit', criterionId: $criterion->id)
        ->assertSeeHtml('id="reevaluation-criterion-intermediate-2"')
        ->assertSeeHtml('id="reevaluation-criterion-intermediate-3"')
        ->set('form.intermediate_labels.2', '  Precio   con incremento mayor al IPC ')
        ->set('form.intermediate_labels.3', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($criterion->refresh()->intermediate_labels)->toBe([2 => 'Precio con incremento mayor al IPC'])
        ->and(array_keys($criterion->parameters()))->toBe([1, 2, 4, 5]);

    $item = app(ReevaluationWorkflow::class)->create($this->linkage, '2026-07-31')->items()->where('name', 'Precio')->sole();
    expect($item->scaleOptions())->toMatchArray([2 => 'Precio con incremento mayor al IPC', 3 => null]);

    // Al cambiar las escalas se descartan las descripciones que quedan por fuera del rango intermedio.
    app(SaveReevaluationCriterion::class)->execute(['low_value' => 2, 'mid_value' => 3, 'high_value' => 5], $criterion);
    expect($criterion->refresh()->intermediate_labels)->toBeNull();
});
