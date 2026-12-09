<?php

use App\Enums\Status;
use App\Enums\UserStatus;
use App\Models\Characteristic;
use App\Models\CharacteristicOption;
use App\Models\ServicePoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\CharacteristicSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Administrative\App\Actions\RequisitionWorkflow;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Settings\AdministrativeSettings;
use Modules\Administrative\App\Support\ConsumptionCheck;
use Modules\Administrative\App\Support\RequisitionConsumption;

// Alertas por consumo histórico (paso 11, decisiones del 2026-11-24): promedio de los últimos 3 períodos + 50 %.
beforeEach(function (): void {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));
    $this->seed(CharacteristicSeeder::class);
    CharacteristicOption::firstOrCreate(
        ['characteristic_id' => Characteristic::where('code', Article::CATEGORY_CHARACTERISTIC_CODE)->firstOrFail()->id, 'name' => 'Aseo'],
        ['status' => Status::Active],
    );
    app(AdministrativeSettings::class)->fill(['consumption_periods' => 3, 'consumption_tolerance_percent' => 50])->save();

    $this->history = collect(['2026-07-01', '2026-09-01', '2026-11-01'])->map(fn (string $start) => consumptionPeriod($start))->all();
    $this->period = consumptionPeriod('2027-01-01', ['opens_on' => '2026-12-01', 'cutoff_on' => '2026-12-20', 'review_deadline_on' => '2026-12-23']);

    $this->point = ServicePoint::factory()->create(['code' => '1100', 'abbreviation' => 'VALENCIA']);
    $this->employee = User::factory()->create(['name' => 'MILEIDYS', 'lastname' => 'PRUEBA', 'role_id' => null, 'can_request_supplies' => true,
        'status' => UserStatus::Active, 'service_point_id' => $this->point->id]);
    $this->bags = Article::factory()->create(['name' => 'BOLSA DE BASURA BLANCA', 'category' => 'Aseo', 'max_request_quantity' => null, 'status' => Status::Active]);
    $this->soap = Article::factory()->create(['name' => 'JABON LIQUIDO', 'category' => 'Aseo', 'max_request_quantity' => null, 'status' => Status::Active]);

    // 60 bolsas en cada uno de los 3 bimestres anteriores = 30 por mes; esperado en ENE–FEB 2027 = 60; alerta desde 91.
    foreach ($this->history as $period) {
        consumptionRequisition($this->employee, $period, RequisitionStatus::Closed, [$this->bags->id => 60]);
    }
});

function consumptionPeriod(string $start, array $attributes = []): Period
{
    $starts = CarbonImmutable::parse($start);

    return Period::factory()->create([
        'name' => Period::nameFor($starts, 2), 'months' => 2, 'starts_on' => $starts->toDateString(), 'ends_on' => $starts->addMonthNoOverflow()->endOfMonth()->toDateString(),
        'opens_on' => $starts->subMonthNoOverflow()->toDateString(), 'cutoff_on' => $starts->subMonthNoOverflow()->day(20)->toDateString(),
        'review_deadline_on' => $starts->subMonthNoOverflow()->day(24)->toDateString(), ...$attributes,
    ]);
}

/** @param array<int, int> $lines artículo => cantidad aprobada (y pedida) */
function consumptionRequisition(User $employee, Period $period, RequisitionStatus $status, array $lines): Requisition
{
    $requisition = Requisition::factory()->create(['period_id' => $period->id, 'user_id' => $employee->id, 'category' => 'Aseo', 'status' => $status,
        'service_point_id' => $employee->service_point_id]);

    foreach ($lines as $articleId => $quantity) {
        RequisitionItem::factory()->create(['requisition_id' => $requisition->id, 'article_id' => $articleId, 'requested_quantity' => $quantity,
            'approved_quantity' => $status === RequisitionStatus::Draft || $status === RequisitionStatus::Submitted ? null : $quantity]);
    }

    return $requisition->load('period', 'items');
}

it('compara lo pedido con el promedio mensual de los últimos períodos más la tolerancia', function (): void {
    $consumption = app(RequisitionConsumption::class);
    $requisition = consumptionRequisition($this->employee, $this->period, RequisitionStatus::Draft, []);

    expect($consumption->checkLine($requisition, $this->bags->id, 90))->toBeNull();

    $over = $consumption->checkLine($requisition, $this->bags->id, 91);
    expect($over->kind)->toBe(ConsumptionCheck::OVER)
        ->and($over->monthlyAverage)->toBe(30.0)
        ->and($over->expected)->toBe(60.0)
        ->and($over->detail())->toBe('Promedio: 30 por mes · Esperado en el período: 60 · Pedido: 91 (+52 %)');

    // Con historial en la categoría, un artículo que nunca pidió es "nuevo" (informativo, sin observación obligatoria).
    expect($consumption->checkLine($requisition, $this->soap->id, 1)->kind)->toBe(ConsumptionCheck::NEW);
});

it('no alerta sin historial suficiente ni cuenta lo rechazado o sin revisar', function (): void {
    $newcomer = User::factory()->create(['role_id' => null, 'can_request_supplies' => true, 'status' => UserStatus::Active]);
    consumptionRequisition($newcomer, $this->history[2], RequisitionStatus::Approved, [$this->bags->id => 10]);
    consumptionRequisition($newcomer, $this->history[1], RequisitionStatus::Rejected, [$this->bags->id => 10]);
    consumptionRequisition($newcomer, $this->history[0], RequisitionStatus::Submitted, [$this->bags->id => 10]);
    $requisition = consumptionRequisition($newcomer, $this->period, RequisitionStatus::Draft, []);

    // Solo un período cuenta (el aprobado): menos de 2, sin alertas.
    expect(app(RequisitionConsumption::class)->checkLine($requisition, $this->bags->id, 500))->toBeNull()
        ->and(app(RequisitionConsumption::class)->checkLine($requisition, $this->soap->id, 5))->toBeNull();
});

it('exige al empleado justificar la línea que supera su consumo, sin mostrarle la alerta', function (): void {
    $requisition = consumptionRequisition($this->employee, $this->period, RequisitionStatus::Draft, []);

    Livewire::actingAs($this->employee)->test('administrative::pages.requisition-show', ['requisition' => $requisition])
        ->set('articleId', $this->bags->id)->set('quantity', 120)
        ->call('saveItem')
        ->assertHasErrors('observations')
        ->assertSee('Esta cantidad supera tu consumo habitual: escribe en Observación por qué la necesitas.')
        ->set('observations', 'Se abrió una sala de espera nueva.')
        ->call('saveItem')
        ->assertHasNoErrors()
        ->assertDontSee('Sobre el consumo')
        ->assertDontSee('Nuevo para el empleado');

    expect($requisition->items()->sole()->requested_quantity)->toBe(120);
});

it('no deja enviar una línea sobre el consumo sin observación (por ejemplo, copiada)', function (): void {
    $requisition = consumptionRequisition($this->employee, $this->period, RequisitionStatus::Draft, [$this->bags->id => 200]);

    expect(fn () => app(RequisitionWorkflow::class)->submit($requisition))
        ->toThrow(ValidationException::class, 'Supera tu consumo habitual: BOLSA DE BASURA BLANCA.');

    $requisition->items()->update(['observations' => 'Cambio de proveedor de aseo.']);
    expect(app(RequisitionWorkflow::class)->submit($requisition->fresh())->status)->toBe(RequisitionStatus::Submitted);
});

it('muestra las alertas al director y a Administrativa en la requisición y en el consolidado', function (): void {
    $requisition = consumptionRequisition($this->employee, $this->period, RequisitionStatus::Approved, [$this->bags->id => 150, $this->soap->id => 4]);
    $requisition->items()->where('article_id', $this->bags->id)->update(['observations' => 'Sala nueva.']);
    $admin = actingAsAdmin();

    Livewire::actingAs($admin)->test('administrative::pages.requisition-show', ['requisition' => $requisition])
        ->assertSeeHtml('id="requisition-consumption-summary"')
        ->assertSee('1 línea(s) sobre el consumo habitual del empleado.')
        ->assertSee('Sobre el consumo')
        ->assertSee('Nuevo para el empleado')
        ->assertSee('Promedio: 30 por mes · Esperado en el período: 60 · Pedido: 150 (+150 %)');

    $alerts = app(RequisitionConsumption::class)->alertsFor($this->period, 'Aseo');
    expect($alerts)->toHaveCount(2)
        ->and($alerts[0])->toMatchArray(['service_point' => 'VALENCIA', 'article' => 'BOLSA DE BASURA BLANCA', 'requested' => 150, 'kind' => 'over', 'expected' => 60.0, 'observations' => 'Sala nueva.'])
        ->and($alerts[1])->toMatchArray(['article' => 'JABON LIQUIDO', 'kind' => 'new']);

    Livewire::actingAs($admin)->test('administrative::pages.requisition-consolidation')
        ->set('periodId', $this->period->id)->call('selectCategory', 'Aseo')
        ->assertSeeHtml('id="consolidation-alerts"')
        ->assertSee('alerta(s) de consumo');
});

it('las requisiciones Cerradas del sistema anterior no muestran alertas', function (): void {
    $closed = Requisition::query()->where('period_id', $this->history[2]->id)->sole();

    Livewire::actingAs(actingAsAdmin())->test('administrative::pages.requisition-show', ['requisition' => $closed])
        ->assertDontSee('Consumo')
        ->assertDontSeeHtml('id="requisition-consumption-summary"');
});
