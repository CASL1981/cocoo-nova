<?php

use App\Enums\Status;
use App\Models\Characteristic;
use App\Models\CharacteristicOption;
use App\Models\Process;
use App\Models\Provider;
use App\Models\ServicePoint;
use App\Models\User;
use App\Notifications\SystemNotice;
use Database\Seeders\CharacteristicSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Administrative\App\Actions\RegisterKardexMovement;
use Modules\Administrative\App\Actions\RequisitionDeliveries;
use Modules\Administrative\App\Actions\RequisitionManagement;
use Modules\Administrative\App\Actions\RequisitionReview;
use Modules\Administrative\App\Actions\RequisitionWorkflow;
use Modules\Administrative\App\Enums\KardexMovementType;
use Modules\Administrative\App\Enums\PeriodStatus;
use Modules\Administrative\App\Enums\RequisitionItemDeliveryStatus;
use Modules\Administrative\App\Enums\RequisitionLogAction;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Enums\RequisitionType;
use Modules\Administrative\App\Livewire\Requisitions\RequisitionDeliveryPanel;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Delivery;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Settings\AdministrativeSettings;
use Modules\Administrative\App\Support\RequisitionConsolidation;

// Paso 9: consolidado, inicio de la gestión, entregas y recibido. Período con el corte vencido (ayer).
beforeEach(function (): void {
    $this->seed(CharacteristicSeeder::class);

    foreach ([
        Article::CATEGORY_CHARACTERISTIC_CODE => ['Papelería'],
        RequisitionItem::NOT_DELIVERED_REASON_CHARACTERISTIC_CODE => ['Sin existencias'],
        Delivery::RECEIPT_ISSUE_CHARACTERISTIC_CODE => ['Artículo dañado'],
    ] as $code => $names) {
        $characteristic = Characteristic::where('code', $code)->firstOrFail();
        foreach ($names as $name) {
            CharacteristicOption::firstOrCreate(['characteristic_id' => $characteristic->id, 'name' => $name], ['status' => Status::Active]);
        }
    }

    app(AdministrativeSettings::class)->fill(['delivery_mode' => 'single', 'manager_positions' => []])->save();

    $this->period = Period::factory()->pastCutoff()->create();
    $this->process = Process::factory()->create();
    $this->employee = User::factory()->create(['process_id' => $this->process->id, 'can_request_supplies' => true,
        'service_point_id' => ServicePoint::factory()->create(['abbreviation' => 'OFP'])->id]);

    // Artículo de inventario con 4 en el kardex y otro que siempre se compra.
    $this->stocked = Article::factory()->create(['name' => 'RESMA CARTA', 'is_stocked' => true]);
    app(RegisterKardexMovement::class)->execute($this->stocked, KardexMovementType::Opening, 4, today());
    $this->bought = Article::factory()->create(['name' => 'TÓNER NEGRO']);
});

/**
 * Requisición aprobada del empleado con las cantidades indicadas por artículo.
 *
 * @param  array<int, int>  $lines  article_id => cantidad aprobada
 */
function approvedRequisition(User $employee, Period $period, array $lines, RequisitionStatus $status = RequisitionStatus::Approved): Requisition
{
    $requisition = Requisition::factory()->create([
        'period_id' => $period->id, 'user_id' => $employee->id, 'process_id' => $employee->process_id,
        'service_point_id' => $employee->service_point_id, 'category' => 'Papelería', 'status' => $status,
    ]);

    foreach ($lines as $articleId => $quantity) {
        RequisitionItem::factory()->create(['requisition_id' => $requisition->id, 'article_id' => $articleId,
            'requested_quantity' => $quantity, 'approved_quantity' => $quantity]);
    }

    return $requisition;
}

// ---- Inicio de la gestión ----

it('no inicia la gestión antes del corte ni con requisiciones enviadas sin revisar', function (): void {
    approvedRequisition($this->employee, $this->period, [$this->stocked->id => 2]);
    $other = User::factory()->create(['process_id' => $this->process->id, 'can_request_supplies' => true]);
    approvedRequisition($other, $this->period, [$this->bought->id => 1], RequisitionStatus::Submitted);

    $blockers = app(RequisitionManagement::class)->blockers($this->period, 'Papelería');
    expect($blockers)->toHaveCount(1)->and($blockers[0])->toContain('1 requisición(es) enviada(s) sin revisar');

    expect(fn () => app(RequisitionManagement::class)->start($this->period, 'Papelería'))->toThrow(ValidationException::class);

    $open = Period::factory()->create(['starts_on' => now()->addMonths(3)->startOfMonth()]);
    expect(app(RequisitionManagement::class)->blockers($open, 'Papelería')[0])->toContain('Aún no pasa el corte');
});

it('al iniciar la gestión reparte lo aprobado entre inventario y compra en orden de número', function (): void {
    $first = approvedRequisition($this->employee, $this->period, [$this->stocked->id => 3, $this->bought->id => 2]);
    $other = User::factory()->create(['process_id' => $this->process->id, 'can_request_supplies' => true]);
    $second = approvedRequisition($other, $this->period, [$this->stocked->id => 3], RequisitionStatus::Adjusted);

    // Vista previa: 6 aprobadas de la resma, 4 en el kardex → 4 de inventario y 2 a comprar.
    $preview = collect(app(RequisitionConsolidation::class)->for($this->period, 'Papelería')['rows'])->keyBy('name');
    expect($preview['RESMA CARTA'])->toMatchArray(['total' => 6, 'stock' => 4, 'from_stock' => 4, 'to_purchase' => 2])
        ->and($preview['TÓNER NEGRO'])->toMatchArray(['total' => 2, 'stock' => null, 'from_stock' => 0, 'to_purchase' => 2]);

    expect(app(RequisitionManagement::class)->start($this->period, 'Papelería'))->toBe(2);

    $resmaFirst = $first->items()->where('article_id', $this->stocked->id)->sole();
    $resmaSecond = $second->items()->sole();

    expect($first->fresh()->status)->toBe(RequisitionStatus::InManagement)
        ->and($second->fresh()->status)->toBe(RequisitionStatus::InManagement)
        ->and([$resmaFirst->stock_quantity, $resmaFirst->purchase_quantity])->toBe([3, 0])
        ->and([$resmaSecond->stock_quantity, $resmaSecond->purchase_quantity])->toBe([1, 2])
        ->and($resmaSecond->delivery_status)->toBe(RequisitionItemDeliveryStatus::Pending)
        ->and($first->items()->where('article_id', $this->bought->id)->sole()->delivery_status)->toBe(RequisitionItemDeliveryStatus::ToPurchase)
        ->and($this->period->fresh()->status)->toBe(PeriodStatus::Management)
        ->and($first->logs()->where('action', RequisitionLogAction::ManagementStarted)->exists())->toBeTrue()
        ->and(app(RequisitionManagement::class)->started($this->period->id, 'Papelería'))->toBeTrue();

    // Congelado: el consolidado ya no cambia aunque cambie el saldo.
    app(RegisterKardexMovement::class)->execute($this->stocked->fresh(), KardexMovementType::Entry, 10, today());
    $frozen = collect(app(RequisitionConsolidation::class)->for($this->period, 'Papelería')['rows'])->keyBy('name');
    expect($frozen['RESMA CARTA'])->toMatchArray(['from_stock' => 4, 'to_purchase' => 2]);
});

it('una extraordinaria aprobada después del inicio entra sola a la gestión con el saldo no comprometido', function (): void {
    approvedRequisition($this->employee, $this->period, [$this->stocked->id => 3]);
    app(RequisitionManagement::class)->start($this->period, 'Papelería');

    $director = User::factory()->create();
    $this->process->update(['director_id' => $director->id]);
    $extra = approvedRequisition($this->employee, $this->period, [$this->stocked->id => 2], RequisitionStatus::Submitted);
    $extra->update(['type' => RequisitionType::Extraordinary, 'review_process_id' => $this->process->id, 'review_deadline_on' => now()->addDays(3)]);

    $this->actingAs($director);
    app(RequisitionReview::class)->approve($extra->fresh());

    $line = $extra->items()->sole();
    expect($extra->fresh()->status)->toBe(RequisitionStatus::InManagement)
        ->and([$line->stock_quantity, $line->purchase_quantity])->toBe([1, 1]);
});

// ---- Entregas ----

it('entrega lo de inventario con salida del kardex y deja lo de compra pendiente', function (): void {
    Notification::fake();
    $requisition = approvedRequisition($this->employee, $this->period, [$this->stocked->id => 3, $this->bought->id => 2]);
    app(RequisitionManagement::class)->start($this->period, 'Papelería');
    $resma = $requisition->items()->where('article_id', $this->stocked->id)->sole();

    $this->actingAs(actingAsAdmin());
    $delivery = app(RequisitionDeliveries::class)->deliver($requisition->fresh(), [$resma->id => ['quantity' => 3]], today());

    expect($delivery)->not->toBeNull()
        ->and($resma->fresh()->delivered_quantity)->toBe(3)
        ->and($resma->fresh()->delivery_status)->toBe(RequisitionItemDeliveryStatus::Delivered)
        ->and($this->stocked->fresh()->stock_quantity)->toBe(1)
        ->and($delivery->items()->sole()->kardex_movement_id)->not->toBeNull()
        ->and($requisition->fresh()->status)->toBe(RequisitionStatus::PartiallyDelivered);

    Notification::assertSentTo($this->employee, SystemNotice::class);
});

it('en una sola entrega exige el motivo de lo que no se entrega y lo marca como no entregado', function (): void {
    $requisition = approvedRequisition($this->employee, $this->period, [$this->stocked->id => 3]);
    app(RequisitionManagement::class)->start($this->period, 'Papelería');
    $line = $requisition->items()->sole();
    $deliveries = app(RequisitionDeliveries::class);
    $this->actingAs(actingAsAdmin());

    expect(fn () => $deliveries->deliver($requisition->fresh(), [$line->id => ['quantity' => 1]], today()))->toThrow(ValidationException::class);
    expect(fn () => $deliveries->deliver($requisition->fresh(), [$line->id => ['quantity' => 5]], today()))->toThrow(ValidationException::class);

    $deliveries->deliver($requisition->fresh(), [$line->id => ['quantity' => 1, 'reason' => 'Sin existencias']], today());

    expect($line->fresh())->delivered_quantity->toBe(1)->not_delivered_quantity->toBe(2)->not_delivered_reason->toBe('Sin existencias')
        ->and($line->fresh()->delivery_status)->toBe(RequisitionItemDeliveryStatus::Delivered)
        ->and($requisition->fresh()->status)->toBe(RequisitionStatus::Delivered);
});

it('si no se entrega nada y todo queda No entregado, se cierra como Recibida con novedad', function (): void {
    $requisition = approvedRequisition($this->employee, $this->period, [$this->stocked->id => 3]);
    app(RequisitionManagement::class)->start($this->period, 'Papelería');
    $line = $requisition->items()->sole();
    $this->actingAs(actingAsAdmin());

    $delivery = app(RequisitionDeliveries::class)->deliver($requisition->fresh(), [$line->id => ['quantity' => 0, 'reason' => 'Sin existencias']], today());

    expect($delivery)->toBeNull()
        ->and($line->fresh()->delivery_status)->toBe(RequisitionItemDeliveryStatus::NotDelivered)
        ->and($requisition->fresh()->status)->toBe(RequisitionStatus::ReceivedWithIssue);
});

// ---- Recibido y bloqueo ----

it('una entrega sin confirmar bloquea crear y enviar requisiciones hasta confirmar el recibido', function (): void {
    $requisition = approvedRequisition($this->employee, $this->period, [$this->stocked->id => 2]);
    app(RequisitionManagement::class)->start($this->period, 'Papelería');
    $this->actingAs(actingAsAdmin());
    $delivery = app(RequisitionDeliveries::class)->deliver($requisition->fresh(), [$requisition->items()->sole()->id => ['quantity' => 2]], today());

    $next = Period::factory()->create(['starts_on' => now()->addMonths(3)->startOfMonth(), 'opens_on' => today()->subDay()]);
    $workflow = app(RequisitionWorkflow::class);
    expect(fn () => $workflow->create($this->employee, $next, 'Papelería'))->toThrow(ValidationException::class, 'entrega sin confirmar');

    // Una extraordinaria habilitada tampoco se puede enviar.
    $extra = $workflow->enableExtraordinary($this->employee, $next, 'Papelería', 'Faltó para el archivo');
    RequisitionItem::factory()->create(['requisition_id' => $extra->id, 'article_id' => $this->bought->id, 'requested_quantity' => 1]);
    expect(fn () => $workflow->submit($extra->fresh()))->toThrow(ValidationException::class, 'entrega sin confirmar');

    $this->actingAs($this->employee);
    app(RequisitionDeliveries::class)->confirmReceipt($delivery);

    expect($requisition->fresh()->status)->toBe(RequisitionStatus::Received)
        ->and($delivery->fresh()->received_by)->toBe($this->employee->id)
        ->and($workflow->create($this->employee, $next, 'Papelería'))->toBeInstanceOf(Requisition::class);
});

it('el recibido con novedad avisa a Administrativa y por el empleado exige observación', function (): void {
    Notification::fake();
    $manager = userWith('supply-periods-process');
    $requisition = approvedRequisition($this->employee, $this->period, [$this->stocked->id => 2]);
    app(RequisitionManagement::class)->start($this->period, 'Papelería');
    $this->actingAs(actingAsAdmin());
    $line = $requisition->items()->sole();
    $deliveries = app(RequisitionDeliveries::class);
    $first = $deliveries->deliver($requisition->fresh(), [$line->id => ['quantity' => 2]], today());

    expect(fn () => $deliveries->confirmReceipt($first, 'Artículo dañado'))->toThrow(ValidationException::class)
        ->and(fn () => $deliveries->confirmReceipt($first, null, null, onBehalf: true))->toThrow(ValidationException::class);

    $this->actingAs($this->employee);
    $deliveries->confirmReceipt($first, 'Artículo dañado', 'Llegó una resma mojada');

    expect($requisition->fresh()->status)->toBe(RequisitionStatus::ReceivedWithIssue)
        ->and($requisition->logs()->where('action', RequisitionLogAction::ReceivedWithIssue)->exists())->toBeTrue();
    Notification::assertSentTo($manager, SystemNotice::class, fn (SystemNotice $notice) => $notice->title === 'Recibido con novedad');
});

// ---- Pantallas ----

it('el consolidado exige permiso de lectura y el inicio de gestión el de procesar', function (): void {
    approvedRequisition($this->employee, $this->period, [$this->stocked->id => 2]);

    $this->actingAs(User::factory()->create())->get(route('supply-periods.consolidation'))->assertForbidden();

    Livewire::actingAs(userWith('supply-periods-read'))
        ->test('administrative::pages.requisition-consolidation')
        ->set('periodId', $this->period->id)->set('category', 'Papelería')
        ->assertSee('RESMA CARTA')->assertSee('OFP')
        ->call('start')->assertForbidden();

    Livewire::actingAs(userWith(['supply-periods-read', 'supply-periods-process']))
        ->test('administrative::pages.requisition-consolidation')
        ->set('periodId', $this->period->id)->set('category', 'Papelería')
        ->call('start')->assertHasNoErrors()
        ->call('export')->assertFileDownloaded();

    expect(Requisition::query()->where('status', RequisitionStatus::InManagement)->count())->toBe(1);
});

it('registra la entrega desde el panel y el empleado confirma el recibido desde su requisición', function (): void {
    $requisition = approvedRequisition($this->employee, $this->period, [$this->stocked->id => 2]);
    app(RequisitionManagement::class)->start($this->period, 'Papelería');
    $line = $requisition->items()->sole();

    // El empleado no puede registrar entregas.
    Livewire::actingAs($this->employee)->test(RequisitionDeliveryPanel::class, ['requisitionId' => $requisition->id])
        ->call('openDelivery')->assertForbidden();

    Livewire::actingAs(userWith(['supply-periods-read', 'supply-periods-process']))
        ->test(RequisitionDeliveryPanel::class, ['requisitionId' => $requisition->id])
        ->call('openDelivery')
        ->assertSet("lines.{$line->id}.quantity", 2)
        ->call('saveDelivery')->assertHasNoErrors()
        ->assertDispatched('requisition-updated');

    $delivery = Delivery::query()->sole();

    Livewire::actingAs($this->employee)->test('administrative::pages.my-requisition-index')
        ->assertSee('Tienes entregas sin confirmar');

    Livewire::actingAs($this->employee)->test(RequisitionDeliveryPanel::class, ['requisitionId' => $requisition->id])
        ->call('confirmReceipt', $delivery->id)->assertHasNoErrors();

    expect($delivery->fresh()->isReceived())->toBeTrue()
        ->and($requisition->fresh()->status)->toBe(RequisitionStatus::Received);
});

it('calcula el IVA por unidad redondeado al peso siguiente y lo multiplica por la cantidad', function (): void {
    // 10 × 1.050: IVA por unidad 199,50 → 200; IVA de la línea 2.000 (sobre el subtotal 10.500 serían 1.995).
    expect(RequisitionConsolidation::purchaseAmounts(10, '1050.00', '19.00'))->toBe(['subtotal' => 10500, 'unit_vat' => 200, 'vat' => 2000, 'total' => 12500])
        // 3 × 1.234,50 = 3.703,50 → subtotal 3.704; IVA por unidad 234,555 → 235; IVA 705.
        ->and(RequisitionConsolidation::purchaseAmounts(3, '1234.50', '19.00'))->toBe(['subtotal' => 3704, 'unit_vat' => 235, 'vat' => 705, 'total' => 4409])
        // Sin errores de coma flotante: 100 × 19 % es exactamente 19.
        ->and(RequisitionConsolidation::purchaseAmounts(1, '100.00', '19.00'))->toBe(['subtotal' => 100, 'unit_vat' => 19, 'vat' => 19, 'total' => 119])
        ->and(RequisitionConsolidation::purchaseAmounts(2, '6200', '0'))->toBe(['subtotal' => 12400, 'unit_vat' => 0, 'vat' => 0, 'total' => 12400]);
});

it('muestra una caja por categoría con su resumen y cambia de categoría al pulsarla', function (): void {
    approvedRequisition($this->employee, $this->period, [$this->stocked->id => 2]);

    Livewire::actingAs(userWith('supply-periods-read'))
        ->test('administrative::pages.requisition-consolidation')
        ->set('periodId', $this->period->id)
        ->assertSeeHtml('bi-pencil-square')
        ->assertSee('1 aprobada(s)')
        ->call('selectCategory', 'Papelería')
        ->assertSet('category', 'Papelería')
        ->assertSee('RESMA CARTA')
        ->call('selectCategory', 'No existe')
        ->assertNotFound();
});

it('entrega lo disponible de varias requisiciones desde el consolidado, una entrega por requisición', function (): void {
    Notification::fake();
    $other = User::factory()->create(['process_id' => $this->process->id, 'can_request_supplies' => true, 'service_point_id' => $this->employee->service_point_id]);
    $third = User::factory()->create(['process_id' => $this->process->id, 'can_request_supplies' => true, 'service_point_id' => $this->employee->service_point_id]);
    // Saldo 4: la primera toma 3 de inventario (el tóner se compra), la segunda 1 y la tercera queda toda por comprar.
    $first = approvedRequisition($this->employee, $this->period, [$this->stocked->id => 3, $this->bought->id => 2]);
    $second = approvedRequisition($other, $this->period, [$this->stocked->id => 1]);
    $pendingPurchase = approvedRequisition($third, $this->period, [$this->bought->id => 1]);
    app(RequisitionManagement::class)->start($this->period, 'Papelería');

    $page = Livewire::actingAs(userWith(['supply-periods-read', 'supply-periods-process']))
        ->test('administrative::pages.requisition-consolidation')
        ->set('periodId', $this->period->id)->call('selectCategory', 'Papelería')
        ->assertSeeHtml('id="consolidation-bulk-deliver"')
        ->call('openBulkDelivery')
        ->assertSet('bulkIds', [(string) $first->id, (string) $second->id])
        ->assertDontSeeHtml('id="bulk-delivery-'.$pendingPurchase->id.'"');

    $page->set('bulkObservations', 'Ruta del jueves')->call('saveBulkDelivery')->assertHasNoErrors()
        ->assertDontSeeHtml('id="consolidation-bulk-deliver"');

    expect(Delivery::query()->count())->toBe(2)
        ->and($first->fresh()->status)->toBe(RequisitionStatus::PartiallyDelivered)
        ->and($second->fresh()->status)->toBe(RequisitionStatus::Delivered)
        ->and($pendingPurchase->fresh()->status)->toBe(RequisitionStatus::InManagement)
        ->and($this->stocked->fresh()->stock_quantity)->toBe(0)
        ->and(Delivery::query()->where('requisition_id', $first->id)->value('observations'))->toBe('Ruta del jueves');

    Notification::assertSentTo([$this->employee, $other], SystemNotice::class);
});

it('la entrega masiva respeta las requisiciones desmarcadas y exige el permiso de procesar', function (): void {
    $first = approvedRequisition($this->employee, $this->period, [$this->stocked->id => 2]);
    app(RequisitionManagement::class)->start($this->period, 'Papelería');

    Livewire::actingAs(userWith('supply-periods-read'))
        ->test('administrative::pages.requisition-consolidation')
        ->set('periodId', $this->period->id)->call('selectCategory', 'Papelería')
        ->assertDontSeeHtml('id="consolidation-bulk-deliver"')
        ->call('openBulkDelivery')->assertForbidden();

    Livewire::actingAs(userWith(['supply-periods-read', 'supply-periods-process']))
        ->test('administrative::pages.requisition-consolidation')
        ->set('periodId', $this->period->id)->call('selectCategory', 'Papelería')
        ->call('openBulkDelivery')->set('bulkIds', [])
        ->call('saveBulkDelivery')->assertHasErrors('bulkIds');

    expect(Delivery::query()->count())->toBe(0)->and($first->fresh()->status)->toBe(RequisitionStatus::InManagement);
});

it('el estado del consolidado pasa de Entregado a Recibido cuando todos confirman el recibido', function (): void {
    $other = User::factory()->create(['process_id' => $this->process->id, 'can_request_supplies' => true, 'service_point_id' => $this->employee->service_point_id]);
    $first = approvedRequisition($this->employee, $this->period, [$this->stocked->id => 2]);
    $second = approvedRequisition($other, $this->period, [$this->stocked->id => 1]);
    app(RequisitionManagement::class)->start($this->period, 'Papelería');
    $this->actingAs(actingAsAdmin());
    $deliveries = app(RequisitionDeliveries::class);
    $firstDelivery = $deliveries->deliver($first->fresh(), [$first->items()->sole()->id => ['quantity' => 2]], today());
    $secondDelivery = $deliveries->deliver($second->fresh(), [$second->items()->sole()->id => ['quantity' => 1]], today());
    $status = fn () => collect(app(RequisitionConsolidation::class)->for($this->period, 'Papelería')['rows'])->firstWhere('name', 'RESMA CARTA');

    expect($status())->toMatchArray(['status' => 'Entregado', 'status_detail' => '3 sin confirmar recibido']);

    $this->actingAs($this->employee);
    $deliveries->confirmReceipt($firstDelivery);
    expect($status())->toMatchArray(['status' => 'Entregado', 'status_detail' => '1 sin confirmar recibido']);

    $this->actingAs($other);
    $deliveries->confirmReceipt($secondDelivery, 'Artículo dañado', 'Llegó mojada');
    expect($status())->toMatchArray(['status' => 'Recibido con novedad']);
});

it('busca en el consolidado por artículo y por proveedor', function (): void {
    $provider = Provider::factory()->create(['name' => 'PAPELERÍA EJEMPLO S.A.S.']);
    $this->bought->update(['preferred_provider_id' => $provider->id]);
    $this->stocked->update(['preferred_provider_id' => Provider::factory()->create(['name' => 'DISTRIBUIDORA EJEMPLO S.A.S.'])->id]);
    approvedRequisition($this->employee, $this->period, [$this->stocked->id => 1, $this->bought->id => 1]);

    Livewire::actingAs(userWith('supply-periods-read'))
        ->test('administrative::pages.requisition-consolidation')
        ->set('periodId', $this->period->id)->call('selectCategory', 'Papelería')
        ->assertSee(['RESMA CARTA', 'TÓNER NEGRO', '2 de 2 artículo(s)'])
        ->set('searchArticle', 'toner')->assertSee('TÓNER NEGRO')->assertDontSee('RESMA CARTA')
        ->set('searchArticle', '')->set('searchProvider', 'DISTRIBUIDORA EJEMPLO S.A.S.')->assertSee('RESMA CARTA')->assertDontSee('TÓNER NEGRO')
        ->set('searchProvider', 'PAPELERÍA EJEMPLO S.A.S.')->assertSee('1 de 2 artículo(s)')->assertDontSee('RESMA CARTA')
        ->set('searchArticle', 'xyz')->assertSee('Ningún artículo coincide con la búsqueda.');
});
