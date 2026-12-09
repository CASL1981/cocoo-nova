<?php

use App\Enums\Status;
use App\Enums\UserStatus;
use App\Models\Characteristic;
use App\Models\CharacteristicOption;
use App\Models\Process;
use App\Models\ServicePoint;
use App\Models\User;
use Database\Seeders\CharacteristicSeeder;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Administrative\App\Actions\RequisitionDeliveries;
use Modules\Administrative\App\Actions\RequisitionManagement;
use Modules\Administrative\App\Enums\RequisitionDeliverySituation;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Settings\AdministrativeSettings;
use Modules\Administrative\App\Support\RequisitionDeliveryReport;

// Reporte "Entregas de requisiciones por período" (Reportes → Administrativo, decisiones del 2026-11-23).
beforeEach(function (): void {
    Notification::fake();
    $this->seed(CharacteristicSeeder::class);
    $categories = Characteristic::where('code', Article::CATEGORY_CHARACTERISTIC_CODE)->firstOrFail();
    foreach (['Aseo', 'Papelería'] as $name) {
        CharacteristicOption::firstOrCreate(['characteristic_id' => $categories->id, 'name' => $name], ['status' => Status::Active]);
    }
    app(AdministrativeSettings::class)->fill(['delivery_mode' => 'multiple', 'receipt_alert_business_days' => 5])->save();

    // El período se crea con la fecha que usan las pruebas (pastCutoff() es relativo a hoy).
    $this->travelTo('2026-11-23 08:00');
    $this->period = Period::factory()->pastCutoff()->create();
    $this->process = Process::factory()->create(['name' => 'Financiero']);
    $this->point = ServicePoint::factory()->create(['code' => '1100', 'name' => 'FARMACIA CENTRO']);
    $this->article = Article::factory()->create(['name' => 'TÓNER NEGRO', 'category' => 'Papelería']);
});

/** Empleado habilitado para pedir suministros. */
function reportEmployee(string $name, array $attributes = []): User
{
    return User::factory()->create(['name' => $name, 'lastname' => 'PRUEBA', 'role_id' => null, 'can_request_supplies' => true,
        'status' => UserStatus::Active, 'process_id' => test()->process->id, 'service_point_id' => test()->point->id, ...$attributes]);
}

/** Requisición de Papelería con una línea aprobada de 2 unidades. */
function reportRequisition(User $employee, RequisitionStatus $status = RequisitionStatus::Approved): Requisition
{
    $requisition = Requisition::factory()->create(['period_id' => test()->period->id, 'user_id' => $employee->id, 'process_id' => $employee->process_id,
        'service_point_id' => $employee->service_point_id, 'category' => 'Papelería', 'status' => $status]);
    RequisitionItem::factory()->create(['requisition_id' => $requisition->id, 'article_id' => test()->article->id, 'requested_quantity' => 2, 'approved_quantity' => 2]);

    return $requisition;
}

/** Inicia la gestión, simula la compra recibida y entrega en la fecha indicada. */
function reportDeliver(Requisition $requisition, string $date): void
{
    test()->actingAs(actingAsAdmin());
    $line = $requisition->items()->sole();
    $line->update(['purchase_received_quantity' => $line->purchase_quantity]);
    app(RequisitionDeliveries::class)->deliver($requisition->fresh(), [$line->id => ['quantity' => 2]], $date);
}

it('arma una fila por requisición realizada; quien no hizo requisición no aparece', function (): void {
    $unconfirmed = reportEmployee('ANA');
    $received = reportEmployee('BETO');
    reportEmployee('CARLA');
    $review = reportEmployee('ELSA');
    $draft = reportEmployee('FABIO');

    $first = reportRequisition($unconfirmed);
    $second = reportRequisition($received);
    $this->travelTo('2026-11-24 08:00');
    app(RequisitionManagement::class)->start($this->period, 'Papelería');
    // Una extraordinaria enviada después de iniciar la gestión (no bloquea el inicio).
    reportRequisition($review, RequisitionStatus::Submitted);
    reportRequisition($draft, RequisitionStatus::Draft);
    reportDeliver($first, '2026-11-24');
    reportDeliver($second, '2026-11-24');
    test()->actingAs($received);
    app(RequisitionDeliveries::class)->confirmReceipt($second->deliveries()->sole());
    $this->travelTo('2026-12-04 08:00');

    $rows = collect(app(RequisitionDeliveryReport::class)->rows($this->period));

    $ana = $rows->firstWhere('requisition_id', $first->id);
    expect($ana)->toMatchArray(['situation' => RequisitionDeliverySituation::Unconfirmed->value, 'approved' => 2, 'delivered' => 2,
        'pending' => 0, 'deliveries' => 1, 'unconfirmed_since' => '24/11/2026', 'overdue' => true,
        'process' => 'Financiero', 'service_point' => '1100 · FARMACIA CENTRO'])
        ->and($ana['unconfirmed_days'])->toBeGreaterThanOrEqual(5)
        ->and($rows->firstWhere('requisition_id', $second->id))->toMatchArray(['situation' => 'received', 'unconfirmed_days' => null])
        ->and($rows->where('employee', 'ELSA PRUEBA')->firstWhere('category', 'Papelería')['situation'])->toBe('in_review')
        // FABIO la dejó en borrador ("Sin enviar"); CARLA no hizo ninguna y no aparece.
        ->and($rows->firstWhere('user_id', $draft->id)['situation'])->toBe('not_submitted')
        ->and($rows->where('employee', 'CARLA PRUEBA'))->toBeEmpty()
        ->and($rows)->toHaveCount(4);
});

it('el parámetro de días define cuándo una entrega sin confirmar se resalta', function (): void {
    $requisition = reportRequisition(reportEmployee('ANA'));
    $this->travelTo('2026-11-24 08:00');
    app(RequisitionManagement::class)->start($this->period, 'Papelería');
    reportDeliver($requisition, '2026-11-24');
    $this->travelTo('2026-11-26 08:00');

    app(AdministrativeSettings::class)->fill(['receipt_alert_business_days' => 5])->save();
    expect(collect(app(RequisitionDeliveryReport::class)->rows($this->period))->firstWhere('requisition_id', $requisition->id)['overdue'])->toBeFalse();

    app(AdministrativeSettings::class)->fill(['receipt_alert_business_days' => 2])->save();
    expect(collect(app(RequisitionDeliveryReport::class)->rows($this->period))->firstWhere('requisition_id', $requisition->id))
        ->toMatchArray(['unconfirmed_days' => 2, 'overdue' => true]);
});

it('la pantalla exige lectura de períodos, filtra con las tarjetas y exporta lo filtrado', function (): void {
    reportRequisition(reportEmployee('ANA'), RequisitionStatus::Submitted);
    reportRequisition(reportEmployee('BETO'), RequisitionStatus::Draft);

    $this->actingAs(User::factory()->create(['role_id' => null]))->get(route('supply-periods.delivery-report'))->assertForbidden();

    Livewire::actingAs(userWith('supply-periods-read'))
        ->test('administrative::pages.requisition-delivery-report')
        ->set('periodId', $this->period->id)
        ->assertSee(['ANA PRUEBA', 'BETO PRUEBA', 'En revisión', 'Sin enviar'])
        ->call('filterBySituation', 'in_review')
        ->assertSee('ANA PRUEBA')->assertDontSee('BETO PRUEBA')
        ->call('filterBySituation', 'in_review')->assertSee('BETO PRUEBA')
        ->set('filterEmployee', 'beto')->assertDontSee('ANA PRUEBA')
        ->call('export')->assertFileDownloaded();
});

it('guarda los días para alertar el recibido en los parámetros del proceso', function (): void {
    Livewire::actingAs(userWith(['supply-periods-read', 'supply-periods-update']))
        ->test('administrative::pages.period-index')
        ->call('openSettings')
        ->set('settingsForm.receipt_alert_business_days', 0)->call('saveSettings')->assertHasErrors('settingsForm.receipt_alert_business_days')
        ->set('settingsForm.receipt_alert_business_days', 8)->call('saveSettings')->assertHasNoErrors();

    expect(app(AdministrativeSettings::class)->refresh()->receipt_alert_business_days)->toBe(8);
});
