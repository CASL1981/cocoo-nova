<?php

use App\Enums\ProviderScope;
use App\Enums\ServicePointType;
use App\Enums\SignatureStep;
use App\Enums\Status;
use App\Models\Process;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use App\Models\ServicePoint;
use App\Models\User;
use App\Settings\CompanySettings;
use Database\Seeders\CharacteristicOptionSeeder;
use Database\Seeders\CharacteristicSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Administrative\App\Actions\GeneratePurchaseOrders;
use Modules\Administrative\App\Actions\ManagePurchaseOrderLines;
use Modules\Administrative\App\Actions\PurchaseOrderWorkflow;
use Modules\Administrative\App\Actions\ReceivePurchases;
use Modules\Administrative\App\Actions\RequisitionDeliveries;
use Modules\Administrative\App\Actions\RequisitionManagement;
use Modules\Administrative\App\Enums\PurchaseOrderGroup;
use Modules\Administrative\App\Enums\PurchaseOrderStatus;
use Modules\Administrative\App\Enums\RequisitionItemDeliveryStatus;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Exports\RequisitionConsolidationExport;
use Modules\Administrative\App\Mail\PurchaseOrderMail;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\PriceList;
use Modules\Administrative\App\Models\PriceListItem;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Models\PurchaseReceipt;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Settings\AdministrativeSettings;
use Modules\Administrative\App\Support\PurchaseOrderPdf;
use Modules\Administrative\App\Support\RequisitionConsolidation;

// Paso 10: órdenes de compra. Proveedor administrativo activo con lista de precios, Oficina Principal y una farmacia,
// y el director del proceso Administrativo que aprueba.
beforeEach(function (): void {
    $this->seed([CharacteristicSeeder::class, CharacteristicOptionSeeder::class]);
    app(CompanySettings::class)->fill(['minimum_wages' => [(string) now()->year => 1_750_905], 'provider_form_wage_multiplier' => 2])->save();
    app(AdministrativeSettings::class)->fill(['purchase_order_prefix' => '', 'purchase_order_next_number' => 3283, 'purchase_order_number_on' => 'create', 'delivery_mode' => 'single'])->save();

    $this->provider = Provider::factory()->create(['name' => 'PAPELERÍA EJEMPLO S.A.S.', 'email' => 'ventas@papeleria.test']);
    ProviderLinkage::factory()->for($this->provider)->scope(ProviderScope::Administrative)->active()->create(['payment_condition' => 'Crédito', 'payment_term' => '30 días']);

    $this->headquarters = ServicePoint::factory()->create(['code' => '1', 'type' => ServicePointType::Headquarters]);
    $this->pharmacy = ServicePoint::factory()->create(['code' => '1100', 'type' => ServicePointType::Pharmacy]);

    $this->process = Process::factory()->create(['name' => 'Administrativo']);
    $this->director = User::factory()->create(['process_id' => $this->process->id]);
    $this->process->update(['director_id' => $this->director->id]);

    // Resma de kardex sin saldo (todo se compra) y tóner que no es de kardex.
    $this->paper = Article::factory()->create(['name' => 'RESMA CARTA', 'is_stocked' => true, 'preferred_provider_id' => $this->provider->id]);
    $this->toner = Article::factory()->create(['name' => 'TÓNER NEGRO', 'preferred_provider_id' => $this->provider->id]);
    $list = PriceList::factory()->create(['provider_id' => $this->provider->id, 'valid_from' => now()->startOfYear(), 'valid_to' => null]);
    PriceListItem::factory()->create(['price_list_id' => $list->id, 'article_id' => $this->paper->id, 'unit_price' => 1050, 'vat_rate' => 19]);
    PriceListItem::factory()->create(['price_list_id' => $list->id, 'article_id' => $this->toner->id, 'unit_price' => 80000, 'vat_rate' => 19]);

    $this->period = Period::factory()->pastCutoff()->create();
});

/** Requisición aprobada de un empleado de la sede indicada. */
function purchaseRequisition(ServicePoint $point, Period $period, array $lines): Requisition
{
    $employee = User::factory()->create(['service_point_id' => $point->id, 'can_request_supplies' => true]);
    $requisition = Requisition::factory()->create(['period_id' => $period->id, 'user_id' => $employee->id, 'service_point_id' => $point->id,
        'category' => 'Papelería', 'status' => RequisitionStatus::Approved]);

    foreach ($lines as $articleId => $quantity) {
        RequisitionItem::factory()->create(['requisition_id' => $requisition->id, 'article_id' => $articleId, 'requested_quantity' => $quantity, 'approved_quantity' => $quantity]);
    }

    return $requisition;
}

/** Inicia la gestión y genera las órdenes como Administrativa. */
function generateOrders(Period $period): array
{
    test()->actingAs(actingAsAdmin());
    app(RequisitionManagement::class)->start($period, 'Papelería');

    return app(GeneratePurchaseOrders::class)->execute($period, 'Papelería');
}

it('genera una orden para Oficina Principal y otra para farmacias, por C.U., con número al crear y valores enteros', function (): void {
    purchaseRequisition($this->headquarters, $this->period, [$this->paper->id => 10]);
    purchaseRequisition($this->pharmacy, $this->period, [$this->paper->id => 4, $this->toner->id => 1]);
    purchaseRequisition($this->pharmacy, $this->period, [$this->paper->id => 2]);

    ['orders' => $orders] = generateOrders($this->period);
    $byGroup = collect($orders)->keyBy(fn (PurchaseOrder $order) => $order->recipient_group->value);

    $hq = $byGroup[PurchaseOrderGroup::Headquarters->value];
    $pharmacies = $byGroup[PurchaseOrderGroup::Pharmacies->value];
    $paperLine = $pharmacies->items()->where('article_id', $this->paper->id)->sole();

    expect($orders)->toHaveCount(2)
        ->and($hq->number)->toBe('3283')->and($pharmacies->number)->toBe('3284')
        ->and($hq->payment_condition)->toBe('Crédito')
        // 10 × 1.050: IVA por unidad 199,50 → 200; IVA 2.000; total 12.500.
        ->and($hq->subtotal)->toBe(10500)->and($hq->vat_total)->toBe(2000)->and($hq->total)->toBe(12500)
        // Las dos requisiciones de la farmacia quedan en una línea de 6 que cubre ambas.
        ->and($paperLine->quantity)->toBe(6)->and($paperLine->sources()->count())->toBe(2)
        ->and(app(AdministrativeSettings::class)->refresh()->purchase_order_next_number)->toBe(3285);

    // Volver a generar no duplica lo ya pedido.
    expect(fn () => app(GeneratePurchaseOrders::class)->execute($this->period, 'Papelería'))->toThrow(ValidationException::class, 'en una orden vigente');
});

it('no agrega a la orden una línea con un artículo inactivo', function (): void {
    purchaseRequisition($this->headquarters, $this->period, [$this->toner->id => 1]);
    ['orders' => [$order]] = generateOrders($this->period);
    $inactive = Article::factory()->create(['status' => Status::Inactive]);

    expect(fn () => app(ManagePurchaseOrderLines::class)->addLine($order, ['service_point_id' => $this->headquarters->id,
        'article_id' => $inactive->id, 'quantity' => 1, 'unit_price' => 100, 'vat_rate' => 19]))
        ->toThrow(ValidationException::class, 'inactivo');
});

it('el Excel del consolidado no repite nombres de hoja de proveedores', function (): void {
    $row = fn (string $provider) => ['code' => 'ART-1', 'name' => 'X', 'unit' => 'U', 'provider' => $provider, 'quantities' => [], 'total' => 1,
        'stock' => 0, 'from_stock' => 0, 'to_purchase' => 1, 'unit_price' => 1.0, 'vat_rate' => 19.0, 'unit_vat' => 0, 'purchase_subtotal' => 1,
        'purchase_vat' => 0, 'purchase_value' => 1, 'status' => '', 'status_class' => '', 'status_detail' => null];
    $export = new RequisitionConsolidationExport(['servicePoints' => [], 'rows' => [
        $row('DISTRIBUIDORA DE PAPELES DEL CARIBE S.A.S.'), $row('DISTRIBUIDORA DE PAPELES DEL CARIBE LTDA'), $row('Consolidado'),
    ]], 'Prueba');

    $titles = array_map(fn ($sheet) => $sheet->title(), $export->sheets());

    expect($titles)->toHaveCount(4)
        ->and(array_unique(array_map('mb_strtoupper', $titles)))->toHaveCount(4)
        ->and(max(array_map('mb_strlen', $titles)))->toBeLessThanOrEqual(31);
});

it('con el número al aprobar el borrador no consume consecutivo y anularlo libera lo pedido', function (): void {
    app(AdministrativeSettings::class)->fill(['purchase_order_number_on' => 'approve', 'purchase_order_prefix' => 'OC-'])->save();
    purchaseRequisition($this->headquarters, $this->period, [$this->toner->id => 1]);

    ['orders' => [$order]] = generateOrders($this->period);
    expect($order->number)->toBeNull()->and($order->displayNumber())->toBe("Borrador #{$order->id}");

    app(PurchaseOrderWorkflow::class)->void($order, 'El proveedor no tiene existencias');

    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Voided)
        ->and(app(GeneratePurchaseOrders::class)->execute($this->period, 'Papelería')['orders'])->toHaveCount(1);
});

it('revisa, aprueba solo el director del proceso Administrativo, envía y recibe dejando lo comprado listo para entregar', function (): void {
    Mail::fake();
    $requisition = purchaseRequisition($this->pharmacy, $this->period, [$this->paper->id => 4, $this->toner->id => 1]);
    ['orders' => [$order]] = generateOrders($this->period);
    $workflow = app(PurchaseOrderWorkflow::class);

    $workflow->review($order);
    expect(Gate::forUser(actingAsAdmin())->allows('approve', $order->fresh()))->toBeFalse()
        ->and(Gate::forUser($this->director)->allows('approve', $order->fresh()))->toBeTrue();

    $this->actingAs($this->director);
    $workflow->approve($order->fresh());

    $this->actingAs(actingAsAdmin());
    $workflow->send($order->fresh(), 'ventas@papeleria.test');
    Mail::assertSent(PurchaseOrderMail::class, fn (PurchaseOrderMail $mail) => $mail->hasTo('ventas@papeleria.test'));
    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Sent);

    $order->refresh();
    $paperLine = $order->items()->where('article_id', $this->paper->id)->sole();
    $tonerLine = $order->items()->where('article_id', $this->toner->id)->sole();
    app(ReceivePurchases::class)->receiveOrder($order, [$paperLine->id => 4, $tonerLine->id => 1], today(), 'FV-1001');

    $paperItem = $requisition->items()->where('article_id', $this->paper->id)->sole();
    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Received)
        ->and($this->paper->fresh()->stock_quantity)->toBe(4)
        ->and($paperItem->purchase_received_quantity)->toBe(4)
        ->and($paperItem->delivery_status)->toBe(RequisitionItemDeliveryStatus::Pending);

    // Se entrega todo: la resma sale del kardex y el tóner (no es de kardex) se entrega sin movimiento.
    $deliveries = app(RequisitionDeliveries::class);
    $deliveries->deliver($requisition->fresh(), $requisition->items()->get()->mapWithKeys(fn ($item) => [$item->id => ['quantity' => $item->deliverableQuantity()]])->all(), today());

    expect($this->paper->fresh()->stock_quantity)->toBe(0)
        ->and($requisition->fresh()->status)->toBe(RequisitionStatus::Delivered);
});

it('no aprueba con líneas sin precio y bloquea si la vinculación del proveedor está inactiva', function (): void {
    purchaseRequisition($this->headquarters, $this->period, [$this->toner->id => 1]);
    ['orders' => [$order]] = generateOrders($this->period);
    $line = $order->items()->sole();
    $lines = app(ManagePurchaseOrderLines::class);
    $workflow = app(PurchaseOrderWorkflow::class);

    $lines->updatePrice($line, 0, 19);
    $workflow->review($order->fresh());
    $this->actingAs($this->director);
    expect(fn () => $workflow->approve($order->fresh()))->toThrow(ValidationException::class, 'sin precio');

    $this->actingAs(actingAsAdmin());
    $workflow->returnToDraft($order->fresh(), 'Falta el precio negociado');
    $lines->updatePrice($line->fresh(), 75000, 19);
    expect($line->fresh()->list_price)->toBe('80000.00')->and($order->fresh()->total)->toBe(89250);

    $workflow->review($order->fresh());
    ProviderLinkage::query()->where('provider_id', $this->provider->id)->update(['status' => 'inactive']);
    $this->actingAs($this->director);
    expect(fn () => $workflow->approve($order->fresh()))->toThrow(ValidationException::class);
});

it('cerrar con faltantes devuelve lo no recibido a Por comprar y se compra por caja menor', function (): void {
    $requisition = purchaseRequisition($this->pharmacy, $this->period, [$this->toner->id => 3]);
    ['orders' => [$order]] = generateOrders($this->period);
    $workflow = app(PurchaseOrderWorkflow::class);
    $workflow->review($order);
    $this->actingAs($this->director);
    $workflow->approve($order->fresh());
    $this->actingAs(actingAsAdmin());

    $line = $order->items()->sole();
    app(ReceivePurchases::class)->receiveOrder($order->fresh(), [$line->id => 1], today());
    $workflow->closeWithShortages($order->fresh(), 'El proveedor no volverá a tener el tóner');

    $item = $requisition->items()->sole();
    $receiver = app(ReceivePurchases::class);
    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::ClosedWithShortages)
        ->and($receiver->pettyCashAvailable(collect([$item->fresh()])))->toBe([$item->id => 2]);

    expect(fn () => $receiver->pettyCash($requisition, [$item->id => 3], today(), 'RC-1', 150000))->toThrow(ValidationException::class);
    $receiver->pettyCash($requisition, [$item->id => 2], today(), 'RC-1', 150000, 'Compra en el almacén del centro');

    expect($item->fresh()->purchase_received_quantity)->toBe(3)
        ->and($item->fresh()->deliverableQuantity())->toBe(3)
        ->and(PurchaseReceipt::query()->where('petty_cash', true)->sole()->amount_paid)->toBe(150000);
});

it('el listado exige permiso de lectura y el detalle lo ve el director aunque no tenga permiso', function (): void {
    purchaseRequisition($this->headquarters, $this->period, [$this->toner->id => 1]);
    ['orders' => [$order]] = generateOrders($this->period);

    $this->actingAs(User::factory()->create(['role_id' => null]))->get(route('purchase-orders.index'))->assertForbidden();
    $this->actingAs(userWith('purchase-orders-read'))->get(route('purchase-orders.index'))->assertOk()->assertSee('3283');
    $this->actingAs($this->director)->get(route('purchase-orders.show', $order))->assertOk()->assertSee('TÓNER NEGRO');

    Livewire::actingAs(userWith(['purchase-orders-read', 'purchase-orders-process']))
        ->test('administrative::pages.purchase-order-show', ['purchaseOrder' => $order])
        ->call('review')->assertHasNoErrors();
    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Reviewed);

    Livewire::actingAs(userWith(['purchase-orders-read', 'purchase-orders-process']))
        ->test('administrative::pages.purchase-order-show', ['purchaseOrder' => $order])
        ->call('approve')->assertForbidden();
});

it('descarga el PDF y el Excel de la orden', function (): void {
    purchaseRequisition($this->headquarters, $this->period, [$this->toner->id => 1]);
    ['orders' => [$order]] = generateOrders($this->period);

    Livewire::actingAs(userWith('purchase-orders-read'))
        ->test('administrative::pages.purchase-order-show', ['purchaseOrder' => $order])
        ->call('downloadPdf')->assertFileDownloaded('orden-compra-3283.pdf')
        ->call('downloadExcel')->assertFileDownloaded();
});

it('muestra el estado de cada artículo en el consolidado según su orden de compra, recepción y entrega', function (): void {
    $requisition = purchaseRequisition($this->headquarters, $this->period, [$this->toner->id => 2]);
    $status = fn () => collect(app(RequisitionConsolidation::class)->for($this->period, 'Papelería')['rows'])
        ->firstWhere('article_id', $this->toner->id);

    expect($status()['status'])->toBe('Aprobado');

    ['orders' => [$order]] = generateOrders($this->period);
    expect($status())->toMatchArray(['status' => 'En orden de compra', 'status_detail' => 'OC 3283 · 2 por recibir']);

    // Quitar la línea de la orden (ej. se compra por caja menor) la deja Por comprar.
    app(ManagePurchaseOrderLines::class)->removeLine($order->items()->sole());
    expect($status())->toMatchArray(['status' => 'Por comprar', 'status_detail' => '2 sin orden de compra']);

    $item = $requisition->items()->sole();
    app(ReceivePurchases::class)->pettyCash($requisition, [$item->id => 2], today(), 'RC-9', 160000);
    expect($status())->toMatchArray(['status' => 'Por entregar', 'status_detail' => '2 disponible(s)']);

    app(RequisitionDeliveries::class)->deliver($requisition->fresh(), [$item->id => ['quantity' => 2]], today());
    expect($status()['status'])->toBe('Entregado');
});

it('el consolidado oculta Generar órdenes de compra cuando ya no queda nada por pedir', function (): void {
    purchaseRequisition($this->headquarters, $this->period, [$this->toner->id => 1]);
    test()->actingAs($admin = actingAsAdmin());
    app(RequisitionManagement::class)->start($this->period, 'Papelería');

    $page = Livewire::actingAs($admin)->test('administrative::pages.requisition-consolidation')
        ->set('periodId', $this->period->id)->call('selectCategory', 'Papelería')
        ->assertSeeHtml('id="consolidation-generate-orders"');

    $page->call('openGenerate')->assertSet('generateIds', [(string) $this->toner->id])
        ->call('generateOrders')->assertHasNoErrors()->assertDontSeeHtml('id="consolidation-generate-orders"');

    // Anular la orden devuelve lo pedido a "Por comprar" y el botón vuelve.
    app(PurchaseOrderWorkflow::class)->void(PurchaseOrder::query()->sole(), 'El proveedor no tiene existencias');
    $page->call('selectCategory', 'Papelería')->assertSeeHtml('id="consolidation-generate-orders"');
});

/** Revisa, aprueba (director) y deja la orden esperando mercancía. */
function approveOrder(PurchaseOrder $order): PurchaseOrder
{
    $workflow = app(PurchaseOrderWorkflow::class);
    $workflow->review($order->fresh());
    test()->actingAs(test()->director);
    $workflow->approve($order->fresh());
    test()->actingAs(actingAsAdmin());

    return $order->fresh();
}

it('libera el faltante de una línea: vuelve a Por comprar, la orden sigue abierta y se cierra sola sin pendientes', function (): void {
    $requisition = purchaseRequisition($this->pharmacy, $this->period, [$this->paper->id => 4, $this->toner->id => 3]);
    ['orders' => [$order]] = generateOrders($this->period);
    $order = approveOrder($order);
    $paperLine = $order->items()->where('article_id', $this->paper->id)->sole();
    $tonerLine = $order->items()->where('article_id', $this->toner->id)->sole();
    $workflow = app(PurchaseOrderWorkflow::class);

    app(ReceivePurchases::class)->receiveOrder($order, [$tonerLine->id => 1], today());
    expect(fn () => $workflow->releaseShortage($tonerLine->fresh(), ''))->toThrow(ValidationException::class, 'por qué');

    $workflow->releaseShortage($tonerLine->fresh(), 'El proveedor no tiene el tóner');
    $tonerItem = $requisition->items()->where('article_id', $this->toner->id)->sole();

    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived)
        ->and($tonerLine->fresh())->released_quantity->toBe(2)->and($tonerLine->fresh()->pendingQuantity())->toBe(0)
        ->and(app(ReceivePurchases::class)->pettyCashAvailable(collect([$tonerItem])))->toBe([$tonerItem->id => 2])
        ->and($order->logs()->where('action', 'shortage_released')->sole()->comment)->toContain('TÓNER NEGRO')
        ->and(fn () => $workflow->releaseShortage($tonerLine->fresh(), 'Otra vez'))->toThrow(ValidationException::class, 'nada pendiente');

    // Recibir el resto de la otra línea la deja Cerrada con faltantes (tuvo un faltante liberado).
    app(ReceivePurchases::class)->receiveOrder($order->fresh(), [$paperLine->id => 4], today());
    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::ClosedWithShortages);

    // Desde la pantalla: sin la línea pendiente ya no se ofrece el botón.
    Livewire::actingAs(actingAsAdmin())->test('administrative::pages.purchase-order-show', ['purchaseOrder' => $order])
        ->assertSee('Liberado: 2')->assertDontSeeHtml('id="po-release-'.$tonerLine->id.'"');
});

it('liberar el faltante de la última línea pendiente cierra la orden; desde la pantalla pide el permiso process', function (): void {
    purchaseRequisition($this->pharmacy, $this->period, [$this->toner->id => 3]);
    ['orders' => [$order]] = generateOrders($this->period);
    $order = approveOrder($order);
    $line = $order->items()->sole();

    Livewire::actingAs(User::factory()->create(['role_id' => null])->givePermissionTo('purchase-orders-read'))->test('administrative::pages.purchase-order-show', ['purchaseOrder' => $order])
        ->assertDontSeeHtml('id="po-release-'.$line->id.'"')->call('openRelease', $line->id)->assertForbidden();

    Livewire::actingAs(userWith(['purchase-orders-read', 'purchase-orders-process']))->test('administrative::pages.purchase-order-show', ['purchaseOrder' => $order])
        ->call('openRelease', $line->id)->call('saveRelease')->assertHasErrors('reason')
        ->set('reason', 'El proveedor descontinuó la referencia')->call('saveRelease')->assertHasNoErrors();

    expect($order->fresh())->status->toBe(PurchaseOrderStatus::ClosedWithShortages)->closing_reason->toBe('Faltantes liberados por línea.')
        ->and($line->fresh()->release_reason)->toBe('El proveedor descontinuó la referencia');
});

it('al generar se desmarcan artículos: quedan Por comprar para caja menor', function (): void {
    purchaseRequisition($this->headquarters, $this->period, [$this->paper->id => 2, $this->toner->id => 1]);
    test()->actingAs($admin = actingAsAdmin());
    app(RequisitionManagement::class)->start($this->period, 'Papelería');

    Livewire::actingAs($admin)->test('administrative::pages.requisition-consolidation')
        ->set('periodId', $this->period->id)->call('selectCategory', 'Papelería')
        ->call('openGenerate')->assertSee(['RESMA CARTA', 'TÓNER NEGRO'])
        ->set('generateIds', [])->call('generateOrders')->assertHasErrors('generateIds')
        ->set('generateIds', [(string) $this->paper->id])->call('generateOrders')->assertHasNoErrors()
        // Queda el tóner: el botón sigue y también la compra por caja menor.
        ->assertSeeHtml('id="consolidation-generate-orders"')->assertSeeHtml('id="consolidation-petty-cash"');

    $order = PurchaseOrder::query()->sole();
    expect($order->items()->pluck('article_id')->all())->toBe([$this->paper->id])
        ->and(collect(app(GeneratePurchaseOrders::class)->orderable($this->period, 'Papelería'))->pluck('article_id')->all())->toBe([$this->toner->id]);
});

it('compra por caja menor desde el consolidado con un soporte, repartida por número de requisición', function (): void {
    $first = purchaseRequisition($this->headquarters, $this->period, [$this->paper->id => 2, $this->toner->id => 1]);
    $second = purchaseRequisition($this->pharmacy, $this->period, [$this->paper->id => 3]);
    test()->actingAs($admin = actingAsAdmin());
    app(RequisitionManagement::class)->start($this->period, 'Papelería');

    $page = Livewire::actingAs($admin)->test('administrative::pages.requisition-consolidation')
        ->set('periodId', $this->period->id)->call('selectCategory', 'Papelería')
        ->call('openPettyCash')->assertSee(['RESMA CARTA', 'TÓNER NEGRO'])
        ->set("pettyQuantities.{$this->paper->id}", 6)->set('pettyDocument', 'RC-77')->set('pettyAmount', 25000)
        ->call('savePettyCash')->assertHasErrors("pettyQuantities.{$this->paper->id}")
        ->set("pettyQuantities.{$this->paper->id}", 4)->set('pettyDocument', '')
        ->call('savePettyCash')->assertHasErrors('pettyDocument')
        ->set('pettyDocument', 'RC-77')->call('savePettyCash')->assertHasNoErrors();

    $firstPaper = $first->items()->where('article_id', $this->paper->id)->sole();
    $secondPaper = $second->items()->where('article_id', $this->paper->id)->sole();
    $receipt = PurchaseReceipt::query()->where('petty_cash', true)->sole();

    // 4 resmas: 2 a la primera requisición y 2 a la segunda (que pidió 3); un solo soporte y su Entrada de kardex.
    expect($firstPaper->purchase_received_quantity)->toBe(2)->and($secondPaper->purchase_received_quantity)->toBe(2)
        ->and($receipt->amount_paid)->toBe(25000)->and($receipt->items()->count())->toBe(2)
        ->and($this->paper->fresh()->stock_quantity)->toBe(4)
        ->and($second->logs()->where('action', 'petty_cash_purchase')->sole()->comment)->toContain('RC-77')
        ->and(collect(app(ReceivePurchases::class)->pettyCashArticles($this->period, 'Papelería'))->pluck('available', 'name')->all())
        ->toBe(['RESMA CARTA' => 1, 'TÓNER NEGRO' => 1]);

    // Quien no tiene el permiso process de órdenes de compra no la registra.
    Livewire::actingAs(User::factory()->create(['role_id' => null])->givePermissionTo('supply-periods-read'))->test('administrative::pages.requisition-consolidation')
        ->set('periodId', $this->period->id)->call('selectCategory', 'Papelería')
        ->assertDontSeeHtml('id="consolidation-petty-cash"')->call('openPettyCash')->assertForbidden();
});

it('el listado indica qué órdenes ya se enviaron al proveedor y filtra por ese indicador', function (): void {
    $sent = PurchaseOrder::factory()->create(['provider_id' => $this->provider->id, 'number' => '9001', 'status' => PurchaseOrderStatus::Received,
        'sent_at' => '2026-11-10 08:30:00', 'sent_to' => 'ventas@papeleria.test']);
    $pending = PurchaseOrder::factory()->create(['provider_id' => $this->provider->id, 'number' => '9002', 'status' => PurchaseOrderStatus::Approved]);

    Livewire::actingAs(actingAsAdmin())->test('administrative::pages.purchase-order-index')
        ->assertSeeInOrder(['9002', 'Sin enviar', '9001', '10/11/2026'])
        ->assertSeeHtml('data-sent="yes"')->assertSeeHtml('data-sent="no"')->assertSee('ventas@papeleria.test')
        ->set('filterSent', 'yes')->assertSee('9001')->assertDontSee('9002')
        ->set('filterSent', 'no')->assertSee('9002')->assertDontSee('9001');
});

it('con la firma electrónica activa, revisar y aprobar piden la contraseña y dejan el sello', function (): void {
    app(AdministrativeSettings::class)->fill(['purchase_order_electronic_signature' => true])->save();
    purchaseRequisition($this->pharmacy, $this->period, [$this->toner->id => 1]);
    ['orders' => [$order]] = generateOrders($this->period);
    $admin = auth()->user();

    // Sin pasar por la contraseña no se puede revisar; con una contraseña errada tampoco.
    Livewire::actingAs($admin)->test('administrative::pages.purchase-order-show', ['purchaseOrder' => $order])
        ->assertSee('Revisar y firmar')
        ->call('review')->assertForbidden();

    Livewire::actingAs($admin)->test('administrative::pages.purchase-order-show', ['purchaseOrder' => $order])
        ->sign('review', 'errada')->assertHasErrors('signaturePassword');
    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Draft);

    Livewire::actingAs($admin)->test('administrative::pages.purchase-order-show', ['purchaseOrder' => $order])
        ->sign('review')->assertHasNoErrors();
    Livewire::actingAs($this->director)->test('administrative::pages.purchase-order-show', ['purchaseOrder' => $order])
        ->assertSee('Aprobar y firmar')
        ->sign('approve')->assertHasNoErrors()
        ->assertSee('firmó (');

    $order = $order->fresh(['signatures']);
    $review = $order->signatureFor(SignatureStep::PurchaseOrderReview);
    $approval = $order->signatureFor(SignatureStep::PurchaseOrderApproval);

    expect($order->status)->toBe(PurchaseOrderStatus::Approved)
        ->and($review->user_id)->toBe($admin->id)
        ->and($approval->user_id)->toBe($this->director->id)
        ->and($approval->load('signable')->matchesDocument())->toBeTrue()
        ->and($review->load('signable')->matchesDocument())->toBeTrue()
        ->and($order->signatureDescription())->toContain('FO-400-28 · Orden de compra');

    // El PDF se genera con los sellos (el contenido firmado no incluye el número ni lo recibido).
    expect(PurchaseOrderPdf::render($order))->toStartWith('%PDF');

    // Devolver a borrador anula las firmas.
    app(PurchaseOrderWorkflow::class)->returnToDraft($order, 'Cambiar el precio negociado.');
    expect($order->signatures()->whereNull('voided_at')->count())->toBe(0);
});

it('con la firma apagada (por defecto) revisar y aprobar no piden contraseña ni guardan firmas', function (): void {
    purchaseRequisition($this->pharmacy, $this->period, [$this->toner->id => 1]);
    ['orders' => [$order]] = generateOrders($this->period);

    Livewire::actingAs(auth()->user())->test('administrative::pages.purchase-order-show', ['purchaseOrder' => $order])
        ->assertDontSee('Revisar y firmar')
        ->call('review')->assertHasNoErrors();

    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Reviewed)
        ->and($order->signatures()->count())->toBe(0);
});
