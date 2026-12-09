<?php

use App\Enums\Status;
use App\Models\Characteristic;
use App\Models\CharacteristicOption;
use App\Models\Holiday;
use App\Models\User;
use Database\Seeders\CharacteristicSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Administrative\App\Actions\GeneratePeriods;
use Modules\Administrative\App\Actions\ManageRequisitionLines;
use Modules\Administrative\App\Actions\RequisitionWorkflow;
use Modules\Administrative\App\Actions\SavePeriod;
use Modules\Administrative\App\Enums\PeriodStatus;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Enums\RequisitionType;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Settings\AdministrativeSettings;

// Categorías de artículos (Papelería, Aseo, Cafetería) en Características.
beforeEach(function (): void {
    $this->seed(CharacteristicSeeder::class);
    $characteristic = Characteristic::where('code', Article::CATEGORY_CHARACTERISTIC_CODE)->firstOrFail();
    foreach (['Papelería', 'Aseo', 'Cafetería'] as $category) {
        CharacteristicOption::firstOrCreate(['characteristic_id' => $characteristic->id, 'name' => $category], ['status' => Status::Active]);
    }
});

/** Empleado habilitado para pedir. */
function requester(array $attributes = []): User
{
    return User::factory()->create(['can_request_supplies' => true, ...$attributes]);
}

function settings(array $values): void
{
    $settings = app(AdministrativeSettings::class);
    $settings->fill($values)->save();
}

// ---- Períodos ----

it('genera los períodos del año con la frecuencia configurada y sin cruzarse', function (int $months, int $expected): void {
    settings(['period_months' => $months, 'cutoff_day' => 20, 'review_business_days' => 2]);

    expect(app(GeneratePeriods::class)->execute(2027))->toBe($expected)
        ->and(app(GeneratePeriods::class)->execute(2027))->toBe(0);

    $first = Period::query()->orderBy('starts_on')->firstOrFail();
    expect($first->months)->toBe($months)->and($first->starts_on->toDateString())->toBe('2027-01-01');
})->with([[1, 12], [2, 6], [3, 4]]);

it('genera trimestrales después de eliminar los mensuales del mismo año', function (): void {
    settings(['period_months' => 1]);
    app(GeneratePeriods::class)->execute(2027);
    Period::query()->get()->each->delete();

    settings(['period_months' => 3]);
    expect(app(GeneratePeriods::class)->execute(2027))->toBe(4)
        ->and(Period::query()->pluck('name')->all())->toBe(['ENE–MAR 2027', 'ABR–JUN 2027', 'JUL–SEP 2027', 'OCT–DIC 2027'])
        // Los mensuales eliminados con la misma fecha de inicio se borran; los demás siguen eliminados.
        ->and(Period::onlyTrashed()->count())->toBe(8);

    // Un mensual eliminado no se restaura encima del trimestre.
    $february = Period::onlyTrashed()->where('name', 'FEB 2027')->firstOrFail();
    expect(userWith('supply-periods-reverse')->can('restore', $february))->toBeFalse();
});

it('avisa por qué no elimina, no restaura o no genera períodos', function (): void {
    $admin = userWith(['supply-periods-read', 'supply-periods-create', 'supply-periods-delete', 'supply-periods-reverse']);
    settings(['period_months' => 2]);
    app(GeneratePeriods::class)->execute(2027);
    $january = Period::query()->where('name', 'ENE–FEB 2027')->firstOrFail();
    Requisition::factory()->create(['period_id' => $january->id]);

    // Eliminar: el período con requisiciones se omite con su motivo.
    Livewire::actingAs($admin)->test('administrative::pages.period-index')
        ->set('selected', [$january->id])
        ->call('deleteSelected')
        ->assertDispatched('toast', fn (string $event, array $params) => str_contains(json_encode($params, JSON_UNESCAPED_UNICODE), 'tienen requisiciones'));

    // Restaurar: un mensual eliminado que se cruza con un período vigente.
    $monthly = Period::factory()->create(['name' => 'FEB 2027', 'months' => 1, 'starts_on' => '2027-02-01', 'ends_on' => '2027-02-28',
        'cutoff_on' => '2027-02-22', 'review_deadline_on' => '2027-02-24']);
    $monthly->delete();
    Livewire::actingAs($admin)->test('administrative::pages.period-index')
        ->set('selected', [$monthly->id])
        ->call('restoreSelected')
        ->assertDispatched('toast', fn (string $event, array $params) => str_contains(json_encode($params, JSON_UNESCAPED_UNICODE), 'se cruzan con un período vigente'));

    // Generar: un período eliminado con requisiciones en la misma fecha de inicio detiene la generación.
    $deleted = Period::factory()->create(['name' => 'ENE–FEB 2028', 'starts_on' => '2028-01-01', 'ends_on' => '2028-02-29',
        'cutoff_on' => '2028-01-20', 'review_deadline_on' => '2028-01-24']);
    Requisition::factory()->create(['period_id' => $deleted->id]);
    $deleted->delete();

    Livewire::actingAs($admin)->test('administrative::pages.period-index')
        ->set('generateYear', 2028)
        ->call('generate')
        ->assertHasErrors('generateYear');

    expect(Period::query()->whereYear('starts_on', 2028)->count())->toBe(0);
});

it('corre el corte al siguiente día hábil y calcula el plazo de revisión', function (): void {
    settings(['period_months' => 2, 'cutoff_day' => 20, 'review_business_days' => 2]);
    // Los pedidos de JUL–AGO se hacen en junio. 20/06/2027 es domingo y el 21 un festivo de prueba: el corte pasa al martes 22.
    Holiday::factory()->create(['date' => '2027-06-21']);

    $period = app(SavePeriod::class)->execute(['starts_on' => '2027-07-01', 'months' => 2]);

    expect($period->name)->toBe('JUL–AGO 2027')
        ->and($period->ends_on->toDateString())->toBe('2027-08-31')
        ->and($period->opens_on->toDateString())->toBe('2027-06-01')
        ->and($period->cutoff_on->toDateString())->toBe('2027-06-22')
        ->and($period->review_deadline_on->toDateString())->toBe('2027-06-24');
});

it('al cambiar a mensual sigue después del último período sin tocar los existentes', function (): void {
    settings(['period_months' => 2]);
    app(SavePeriod::class)->execute(['starts_on' => '2027-01-01', 'months' => 2]);
    app(SavePeriod::class)->execute(['starts_on' => '2027-03-01', 'months' => 2]);

    settings(['period_months' => 1]);
    app(GeneratePeriods::class)->execute(2027);

    expect(Period::query()->where('months', 2)->count())->toBe(2)
        ->and(Period::query()->where('months', 1)->orderBy('starts_on')->value('name'))->toBe('MAY 2027')
        ->and(Period::query()->count())->toBe(10);
});

it('rechaza períodos cruzados y cambiar inicio o duración con requisiciones', function (): void {
    $period = app(SavePeriod::class)->execute(['starts_on' => '2027-01-01', 'months' => 2]);

    expect(fn () => app(SavePeriod::class)->execute(['starts_on' => '2027-02-01', 'months' => 1]))->toThrow(ValidationException::class);

    Requisition::factory()->create(['period_id' => $period->id]);

    expect(fn () => app(SavePeriod::class)->execute(['starts_on' => '2027-01-01', 'months' => 1], $period))->toThrow(ValidationException::class)
        ->and(app(SavePeriod::class)->execute(['starts_on' => '2027-01-01', 'months' => 2, 'cutoff_on' => '2026-12-18'], $period)->cutoff_on->toDateString())->toBe('2026-12-18');
});

it('exige el corte en el mes anterior al inicio y abre los pedidos el día 1 de ese mes', function (): void {
    settings(['period_months' => 2, 'cutoff_day' => 20, 'review_business_days' => 2]);

    // NOV–DIC 2026: pedidos del 01/10 al 20/10/2026 (martes), revisión hasta el 22/10.
    $period = app(SavePeriod::class)->execute(['starts_on' => '2026-11-01', 'months' => 2]);

    expect($period->opens_on->toDateString())->toBe('2026-10-01')
        ->and($period->cutoff_on->toDateString())->toBe('2026-10-20')
        ->and($period->review_deadline_on->toDateString())->toBe('2026-10-22');

    // Un corte dentro del período o dos meses antes no se acepta.
    expect(fn () => app(SavePeriod::class)->execute(['starts_on' => '2026-11-01', 'months' => 2, 'cutoff_on' => '2026-11-05'], $period))->toThrow(ValidationException::class)
        ->and(fn () => app(SavePeriod::class)->execute(['starts_on' => '2026-11-01', 'months' => 2, 'cutoff_on' => '2026-09-30'], $period))->toThrow(ValidationException::class);
});

it('recibe pedidos solo del día 1 al corte del mes anterior y el período activo cambia al abrir el siguiente', function (): void {
    settings(['period_months' => 2, 'cutoff_day' => 20, 'review_business_days' => 2]);
    $novDec = app(SavePeriod::class)->execute(['starts_on' => '2026-11-01', 'months' => 2]);
    $janFeb = app(SavePeriod::class)->execute(['starts_on' => '2027-01-01', 'months' => 2]);

    $this->travelTo('2026-09-30');
    expect($novDec->acceptsOrdinaryRequisitions())->toBeFalse()->and($novDec->phaseLabel())->toBe('Programado');

    $this->travelTo('2026-10-01');
    expect($novDec->acceptsOrdinaryRequisitions())->toBeTrue()->and(Period::active()?->id)->toBe($novDec->id);

    $this->travelTo('2026-10-21');
    expect($novDec->acceptsOrdinaryRequisitions())->toBeFalse()->and($novDec->phaseLabel())->toBe('En revisión');

    // En noviembre nadie pide (solo extraordinarias): NOV–DIC sigue siendo el período de trabajo.
    $this->travelTo('2026-11-25');
    expect(Period::active()?->id)->toBe($novDec->id)->and($janFeb->acceptsOrdinaryRequisitions())->toBeFalse();

    $this->travelTo('2026-12-01');
    expect(Period::active()?->id)->toBe($janFeb->id)->and($janFeb->acceptsOrdinaryRequisitions())->toBeTrue();
});

it('guarda los parámetros del proceso solo con permiso', function (): void {
    Livewire::actingAs(userWith('supply-periods-read'))
        ->test('administrative::pages.period-index')
        ->call('openSettings')
        ->assertForbidden();

    Livewire::actingAs(userWith(['supply-periods-read', 'supply-periods-update']))
        ->test('administrative::pages.period-index')
        ->call('openSettings')
        ->set('settingsForm.period_months', 1)
        ->set('settingsForm.cutoff_day', 15)
        ->call('saveSettings')
        ->assertHasNoErrors();

    expect(app(AdministrativeSettings::class)->refresh()->period_months)->toBe(1)
        ->and(app(AdministrativeSettings::class)->cutoff_day)->toBe(15);
});

// ---- Requisiciones ----

it('crea una requisición ordinaria por categoría y no la repite', function (): void {
    $employee = requester();
    $period = Period::factory()->create();
    $workflow = app(RequisitionWorkflow::class);

    $paper = $workflow->create($employee, $period, 'Papelería');
    $workflow->create($employee, $period, 'Aseo');

    expect($paper->type)->toBe(RequisitionType::Ordinary)
        ->and($paper->status)->toBe(RequisitionStatus::Draft)
        ->and(fn () => $workflow->create($employee, $period, 'Papelería'))->toThrow(ValidationException::class)
        ->and(fn () => $workflow->create(User::factory()->create(), $period, 'Cafetería'))->toThrow(ValidationException::class)
        ->and(fn () => $workflow->create($employee, Period::factory()->pastCutoff()->create(['starts_on' => '2020-01-01', 'ends_on' => '2020-02-29', 'cutoff_on' => '2020-01-20']), 'Cafetería'))
        ->toThrow(ValidationException::class);
});

it('solo acepta artículos activos de la categoría hasta el tope mensual por los meses del período', function (): void {
    $requisition = Requisition::factory()->create(['category' => 'Papelería']);
    $lines = app(ManageRequisitionLines::class);
    $pens = Article::factory()->create(['category' => 'Papelería', 'max_request_quantity' => 3]);

    $lines->save($requisition, ['article_id' => $pens->id, 'requested_quantity' => 6]);  // 3 por mes × 2 meses.

    expect(fn () => $lines->save($requisition, ['article_id' => Article::factory()->create(['category' => 'Papelería', 'max_request_quantity' => 3])->id, 'requested_quantity' => 7]))
        ->toThrow(ValidationException::class)
        ->and(fn () => $lines->save($requisition, ['article_id' => Article::factory()->create(['category' => 'Aseo'])->id, 'requested_quantity' => 1]))
        ->toThrow(ValidationException::class)
        ->and(fn () => $lines->save($requisition, ['article_id' => Article::factory()->create(['category' => 'Papelería', 'status' => Status::Inactive])->id, 'requested_quantity' => 1]))
        ->toThrow(ValidationException::class)
        ->and(fn () => $lines->save($requisition, ['article_id' => $pens->id, 'requested_quantity' => 1]))
        ->toThrow(ValidationException::class);
});

it('copia la requisición anterior de la misma categoría ajustando al tope', function (): void {
    $employee = requester();
    $old = Requisition::factory()->create(['user_id' => $employee->id, 'category' => 'Aseo', 'status' => 'submitted',
        'period_id' => Period::factory()->create(['starts_on' => '2020-01-01', 'ends_on' => '2020-02-29', 'cutoff_on' => '2020-01-20', 'review_deadline_on' => '2020-01-22'])->id]);
    $soap = Article::factory()->create(['category' => 'Aseo', 'max_request_quantity' => 2]);
    $inactive = Article::factory()->create(['category' => 'Aseo', 'status' => Status::Inactive]);
    RequisitionItem::factory()->create(['requisition_id' => $old->id, 'article_id' => $soap->id, 'requested_quantity' => 10]);
    RequisitionItem::factory()->create(['requisition_id' => $old->id, 'article_id' => $inactive->id]);

    $current = Requisition::factory()->create(['user_id' => $employee->id, 'category' => 'Aseo']);

    expect(app(ManageRequisitionLines::class)->copyPrevious($current))->toBe(1)
        ->and($current->items()->value('requested_quantity'))->toBe(4);
});

it('envía con artículos y bloquea la edición después', function (): void {
    $requisition = Requisition::factory()->create();
    $workflow = app(RequisitionWorkflow::class);

    expect(fn () => $workflow->submit($requisition))->toThrow(ValidationException::class);

    RequisitionItem::factory()->create(['requisition_id' => $requisition->id]);
    $workflow->submit($requisition->refresh());

    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Submitted)
        ->and($requisition->submitted_at)->not->toBeNull()
        ->and(fn () => app(ManageRequisitionLines::class)->save($requisition, ['article_id' => Article::factory()->create()->id, 'requested_quantity' => 1]))
        ->toThrow(ValidationException::class);
});

it('devuelve a borrador con permiso y exige comentario después del corte', function (): void {
    $period = Period::factory()->pastCutoff()->create();
    $requisition = Requisition::factory()->create(['period_id' => $period->id, 'status' => 'submitted', 'submitted_at' => now()]);
    RequisitionItem::factory()->create(['requisition_id' => $requisition->id]);

    Livewire::actingAs(userWith('supply-periods-read'))
        ->test('administrative::pages.requisition-show', ['requisition' => $requisition])
        ->call('openRevert')
        ->assertForbidden();

    Livewire::actingAs(userWith(['supply-periods-read', 'supply-periods-reverse']))
        ->test('administrative::pages.requisition-show', ['requisition' => $requisition])
        ->call('openRevert')
        ->call('revert')
        ->assertHasErrors(['revertComment'])
        ->set('revertComment', 'Faltó incluir el tóner de la impresora.')
        ->call('revert')
        ->assertHasNoErrors();

    $requisition->refresh()->load('period');
    expect($requisition->status)->toBe(RequisitionStatus::Draft)
        ->and($requisition->reopened_at)->not->toBeNull()
        // Reabierta después del corte: el empleado aún puede corregirla y no queda "No enviada".
        ->and($requisition->isEditable())->toBeTrue()
        ->and(app(RequisitionWorkflow::class)->markUnsubmitted())->toBe(0)
        ->and($requisition->logs()->where('action', 'reverted')->value('comment'))->toBe('Faltó incluir el tóner de la impresora.');
});

it('marca No enviada la ordinaria en borrador al pasar el corte', function (): void {
    $draft = Requisition::factory()->create(['period_id' => Period::factory()->pastCutoff()->create()->id]);
    $extraordinary = Requisition::factory()->create(['period_id' => $draft->period_id, 'type' => 'extraordinary', 'user_id' => $draft->user_id]);

    expect(app(RequisitionWorkflow::class)->markUnsubmitted())->toBe(1)
        ->and($draft->refresh()->status)->toBe(RequisitionStatus::NotSubmitted)
        ->and($extraordinary->refresh()->status)->toBe(RequisitionStatus::Draft);
});

it('cierra el período con el botón: exige nada por revisar, pasa los borradores a No enviada y se reabre', function (): void {
    $period = Period::factory()->pastCutoff()->create();
    $submitted = Requisition::factory()->create(['period_id' => $period->id, 'status' => RequisitionStatus::Submitted]);
    $extra = Requisition::factory()->create(['period_id' => $period->id, 'type' => RequisitionType::Extraordinary]);

    Livewire::actingAs(userWith(['supply-periods-read']))
        ->test('administrative::pages.period-index')
        ->set('selected', [(string) $period->id])
        ->call('closeSelected')
        ->assertForbidden();

    $page = Livewire::actingAs(userWith(['supply-periods-read', 'supply-periods-process', 'supply-periods-reverse']))
        ->test('administrative::pages.period-index')
        ->set('selected', [(string) $period->id])
        ->call('closeSelected');

    expect($period->refresh()->isClosed())->toBeFalse();

    $submitted->update(['status' => RequisitionStatus::Rejected]);
    $page->set('selected', [(string) $period->id])->call('closeSelected');

    expect($period->refresh()->isClosed())->toBeTrue()
        ->and($extra->refresh()->status)->toBe(RequisitionStatus::NotSubmitted)
        ->and($extra->load('period')->isEditable())->toBeFalse();

    $page->set('selected', [(string) $period->id])->call('reopenSelected');

    expect($period->refresh()->status)->toBe(PeriodStatus::Open);
});

it('Administrativa habilita una extraordinaria con justificación para un empleado', function (): void {
    $employee = requester();
    $period = Period::factory()->pastCutoff()->create();

    Livewire::actingAs(userWith('supply-periods-read'))
        ->test('administrative::pages.requisition-admin-index')
        ->call('openExtraordinary')
        ->assertForbidden();

    Livewire::actingAs(userWith(['supply-periods-read', 'supply-periods-process']))
        ->test('administrative::pages.requisition-admin-index')
        ->call('openExtraordinary')
        ->set('extraUserId', $employee->id)
        ->set('extraPeriodId', $period->id)
        ->set('extraCategory', 'Cafetería')
        ->call('enableExtraordinary')
        ->assertHasErrors(['extraJustification'])
        ->set('extraJustification', 'Visita de la junta directiva el viernes.')
        ->call('enableExtraordinary')
        ->assertHasNoErrors();

    $extra = Requisition::sole()->load('period');
    expect($extra->type)->toBe(RequisitionType::Extraordinary)
        ->and($extra->justification)->toBe('Visita de la junta directiva el viernes.')
        // Después del corte la extraordinaria sigue editable.
        ->and($extra->isEditable())->toBeTrue();
});

it('Mis requisiciones es solo para empleados habilitados y crea por categoría', function (): void {
    Period::factory()->create();
    $employee = requester();

    $this->actingAs(User::factory()->create())->get(route('my-requisitions.index'))->assertForbidden();
    $this->actingAs($employee)->get(route('my-requisitions.index'))->assertOk()->assertSee('Papelería')->assertSee('Cafetería');

    Livewire::actingAs($employee)
        ->test('administrative::pages.my-requisition-index')
        ->call('create', 'Aseo')
        ->assertRedirect();

    $requisition = Requisition::sole();
    expect($requisition->category)->toBe('Aseo')->and($requisition->user_id)->toBe($employee->id);

    // Otro empleado no abre una requisición ajena.
    $this->actingAs(requester())->get(route('my-requisitions.show', $requisition))->assertForbidden();
});

it('el empleado agrega artículos y envía desde el detalle', function (): void {
    $employee = requester();
    $requisition = Requisition::factory()->create(['user_id' => $employee->id, 'category' => 'Papelería']);
    $article = Article::factory()->create(['category' => 'Papelería']);

    Livewire::actingAs($employee)
        ->test('administrative::pages.requisition-show', ['requisition' => $requisition])
        ->set('articleId', $article->id)
        ->set('quantity', 4)
        ->set('observations', 'Azul')
        ->call('saveItem')
        ->assertHasNoErrors()
        ->call('submit');

    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Submitted)
        ->and($requisition->items()->value('observations'))->toBe('Azul');
});
