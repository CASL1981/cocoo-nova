<?php

use App\Enums\Status;
use App\Enums\SignatureStep;
use App\Livewire\Concerns\Notifies;
use App\Livewire\Concerns\SignsElectronically;
use App\Models\ServicePoint;
use App\Support\VatRates;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Administrative\App\Actions\ManagePurchaseOrderLines;
use Modules\Administrative\App\Actions\PurchaseOrderWorkflow;
use Modules\Administrative\App\Actions\ReceivePurchases;
use Modules\Administrative\App\Exports\ReportSheet;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Models\PurchaseOrderItem;
use Modules\Administrative\App\Support\PurchaseOrderPdf;
use Modules\Administrative\App\Support\PurchaseOrderRules;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Detalle de una orden de compra (FO-400-28, paso 10): encabezado, líneas por C.U., totales y el historial.
 * Borrador: editar encabezado, precios y líneas (purchase-orders-update). Revisar, enviar, recibir y cerrar con
 * faltantes (purchase-orders-process). Aprobar: director del proceso Administrativo. Devolver y anular
 * (purchase-orders-reverse). PDF y Excel con el formato. Con la firma electrónica de órdenes activa (Parámetros del
 * proceso), Revisar y Aprobar piden la contraseña (SignsElectronically) y quedan con su código de verificación.
 */
new #[Layout('layouts.app')] #[Title('Orden de compra')] class extends Component
{
    use Notifies, SignsElectronically;

    #[Locked]
    public int $orderId;

    // Modal activo: header, price, line, reason, send o receive. Al cerrarlo, <x-modal> escribe false.
    public string|bool|null $modal = null;

    // Motivo de devolver (return), anular (void) o cerrar con faltantes (close).
    #[Locked]
    public string $reasonMode = 'return';

    public string $reason = '';

    /** @var array<string, mixed> */
    public array $header = [];

    #[Locked]
    public ?int $priceItemId = null;

    public string $unitPrice = '';

    public string $vatRate = '';

    /** @var array<string, mixed> */
    public array $line = [];

    // Línea cuyo faltante se libera.
    #[Locked]
    public ?int $releaseItemId = null;

    public string $email = '';

    /** @var array<int|string, int|string|null> */
    public array $receive = [];

    public string $receivedOn = '';

    public string $documentNumber = '';

    public string $receiptObservations = '';

    public function mount(PurchaseOrder $purchaseOrder): void
    {
        Gate::authorize('view', $purchaseOrder);
        $this->orderId = $purchaseOrder->id;
    }

    #[Computed]
    public function order(): PurchaseOrder
    {
        return PurchaseOrder::query()->with(['period:id,name', 'reviewer:id,name,lastname', 'approver:id,name,lastname', 'creator:id,name,lastname', 'signatures'])
            ->findOrFail($this->orderId);
    }

    /** @return Collection<int, PurchaseOrderItem> */
    #[Computed]
    public function items(): Collection
    {
        return $this->order->items()->with(['servicePoint:id,code,name,abbreviation', 'article:id,code'])->withCount('sources')->get()
            ->sortBy(fn (PurchaseOrderItem $item) => [$item->servicePoint?->code, $item->description])->values();
    }

    #[Computed]
    public function canEdit(): bool
    {
        return Gate::allows('update', $this->order);
    }

    /** @return array<string, int> */
    #[Computed]
    public function vatByRate(): array
    {
        return PurchaseOrderPdf::vatByRate($this->order->setRelation('items', $this->items));
    }

    // ---- Encabezado, precios y líneas (borrador) ----

    public function openHeader(): void
    {
        Gate::authorize('update', $this->order);
        $order = $this->order;
        $this->header = [
            'order_date' => $order->order_date->toDateString(), 'delivery_place' => $order->delivery_place, 'delivery_time' => $order->delivery_time,
            'payment_condition' => $order->payment_condition, 'payment_term' => $order->payment_term, 'observations' => $order->observations,
        ];
        $this->openModal('header');
    }

    public function saveHeader(ManagePurchaseOrderLines $lines): void
    {
        Gate::authorize('update', $this->order);
        $data = $this->validate([
            'header.order_date' => ['required', 'date'],
            'header.delivery_place' => ['required', 'string', 'max:255'],
            'header.delivery_time' => ['nullable', 'string', 'max:100'],
            'header.payment_condition' => ['nullable', 'string', 'max:100'],
            'header.payment_term' => ['nullable', 'string', 'max:100'],
            'header.observations' => ['nullable', 'string', 'max:1000'],
        ], [], ['header.order_date' => 'fecha', 'header.delivery_place' => 'sitio de entrega', 'header.delivery_time' => 'tiempo de entrega',
            'header.payment_condition' => 'condición de pago', 'header.payment_term' => 'plazo de pago', 'header.observations' => 'observaciones'])['header'];

        $this->run(fn () => $lines->updateHeader($this->order, $data), 'Encabezado actualizado.');
    }

    public function openPrice(int $itemId): void
    {
        Gate::authorize('update', $this->order);
        $item = $this->items->firstWhere('id', $itemId) ?? abort(404);
        $this->priceItemId = $item->id;
        $this->unitPrice = (string) (float) $item->unit_price;
        $this->vatRate = VatRates::key((float) $item->vat_rate);
        $this->openModal('price');
    }

    public function savePrice(ManagePurchaseOrderLines $lines): void
    {
        Gate::authorize('update', $this->order);
        $item = $this->items->firstWhere('id', $this->priceItemId) ?? abort(404);
        $this->validate(['unitPrice' => ['required', 'numeric', 'min:0'], 'vatRate' => ['required', 'numeric']], [], ['unitPrice' => 'precio', 'vatRate' => 'IVA']);

        $this->run(fn () => $lines->updatePrice($item, $this->unitPrice, $this->vatRate), 'Precio actualizado.', ['unit_price' => 'unitPrice', 'vat_rate' => 'vatRate']);
    }

    public function removeLine(int $itemId, ManagePurchaseOrderLines $lines): void
    {
        Gate::authorize('update', $this->order);
        $item = $this->items->firstWhere('id', $itemId) ?? abort(404);

        $this->run(fn () => $lines->removeLine($item), 'Línea quitada: lo que cubría vuelve a Por comprar.');
    }

    public function openLine(): void
    {
        Gate::authorize('update', $this->order);
        $this->line = ['service_point_id' => null, 'article_id' => null, 'description' => '', 'unit' => '', 'brand' => '', 'quantity' => 1, 'unit_price' => '', 'vat_rate' => VatRates::key(19)];
        $this->openModal('line');
    }

    public function saveLine(ManagePurchaseOrderLines $lines): void
    {
        Gate::authorize('update', $this->order);
        $data = $this->validate([
            'line.service_point_id' => ['required', 'integer'],
            'line.article_id' => ['nullable', 'integer'],
            'line.description' => ['nullable', 'string', 'max:255'],
            'line.unit' => ['nullable', 'string', 'max:100'],
            'line.brand' => ['nullable', 'string', 'max:100'],
            'line.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'line.unit_price' => ['required', 'numeric', 'min:0'],
            'line.vat_rate' => ['required', 'numeric'],
        ], [], ['line.service_point_id' => 'C.U.', 'line.article_id' => 'artículo', 'line.description' => 'descripción', 'line.quantity' => 'cantidad',
            'line.unit_price' => 'precio', 'line.vat_rate' => 'IVA'])['line'];

        $this->run(fn () => $lines->addLine($this->order, $data), 'Línea agregada.', ['service_point_id' => 'line.service_point_id', 'description' => 'line.description',
            'quantity' => 'line.quantity', 'vat_rate' => 'line.vat_rate']);
    }

    /** @return array<int, string> */
    public function servicePointOptions(): array
    {
        return ServicePoint::query()->orderBy('code')->get(['id', 'code', 'name'])->mapWithKeys(fn (ServicePoint $point) => [$point->id => "{$point->code} · {$point->name}"])->all();
    }

    /** @return array<int, string> */
    public function articleOptions(): array
    {
        return Article::query()->where('status', Status::Active)->orderBy('name')->get(['id', 'name', 'unit'])
            ->mapWithKeys(fn (Article $article) => [$article->id => "{$article->name} · {$article->unit}"])->all();
    }

    // ---- Ciclo de la orden ----

    /** Revisar y aprobar se firman con contraseña (AdministrativeSettings::purchase_order_electronic_signature). */
    #[Computed]
    public function signs(): bool
    {
        return app(PurchaseOrderWorkflow::class)->signsElectronically();
    }

    /**
     * Pasos de la orden que se firman con contraseña.
     *
     * @return array<string, array{label: string, warning?: string}>
     */
    protected function signatureActions(): array
    {
        return $this->signs ? [
            'review' => ['label' => SignatureStep::PurchaseOrderReview->label(), 'warning' => 'Queda lista para que la apruebe el director del proceso Administrativo.'],
            'approve' => ['label' => SignatureStep::PurchaseOrderApproval->label(), 'warning' => 'Después se envía al proveedor.'],
        ] : [];
    }

    public function review(PurchaseOrderWorkflow $workflow): void
    {
        Gate::authorize('review', $this->order);

        if ($this->signs) {
            $this->ensureSignatureConfirmed();
        }
        $this->run(fn () => $workflow->review($this->order), 'Orden revisada: quedó lista para aprobar.');
    }

    public function approve(PurchaseOrderWorkflow $workflow): void
    {
        Gate::authorize('approve', $this->order);

        if ($this->signs) {
            $this->ensureSignatureConfirmed();
        }

        try {
            $check = $workflow->approve($this->order);
        } catch (ValidationException $e) {
            $this->toastError(collect($e->errors())->flatten()->first());

            return;
        }

        $this->refreshOrder();
        $check !== null ? $this->toastError("Orden aprobada con alerta: {$check->message}") : $this->toastSuccess('Orden aprobada.');
    }

    public function openReason(string $mode): void
    {
        abort_unless(in_array($mode, ['return', 'void', 'close'], true), 404);
        Gate::authorize(match ($mode) { 'return' => 'returnToDraft', 'void' => 'void', default => 'handleGoods' }, $this->order);
        $this->reasonMode = $mode;
        $this->reason = '';
        $this->openModal('reason');
    }

    public function saveReason(PurchaseOrderWorkflow $workflow): void
    {
        $order = $this->order;
        Gate::authorize(match ($this->reasonMode) { 'return' => 'returnToDraft', 'void' => 'void', default => 'handleGoods' }, $order);
        $this->validate(['reason' => ['required', 'string', 'max:1000']], [], ['reason' => 'motivo']);

        $this->run(fn () => match ($this->reasonMode) {
            'return' => $workflow->returnToDraft($order, $this->reason),
            'void' => $workflow->void($order, $this->reason),
            default => $workflow->closeWithShortages($order, $this->reason),
        }, match ($this->reasonMode) {
            'return' => 'Orden devuelta a borrador.',
            'void' => 'Orden anulada: lo que cubría vuelve a Por comprar.',
            default => 'Orden cerrada con faltantes: lo no recibido vuelve a Por comprar.',
        }, ['comment' => 'reason', 'reason' => 'reason']);
    }

    /** Liberar el faltante de una línea (el proveedor no la entregará): vuelve a Por comprar. */
    public function openRelease(int $itemId): void
    {
        Gate::authorize('handleGoods', $this->order);
        $item = $this->items->firstWhere('id', $itemId) ?? abort(404);
        abort_if($item->pendingQuantity() === 0, 404);
        $this->releaseItemId = $item->id;
        $this->reason = '';
        $this->openModal('release');
    }

    public function saveRelease(PurchaseOrderWorkflow $workflow): void
    {
        Gate::authorize('handleGoods', $this->order);
        $item = $this->items->firstWhere('id', $this->releaseItemId) ?? abort(404);
        $this->validate(['reason' => ['required', 'string', 'max:1000']], [], ['reason' => 'motivo']);

        $this->run(fn () => $workflow->releaseShortage($item, $this->reason), 'Faltante liberado: vuelve a Por comprar en las requisiciones.', ['reason' => 'reason']);
    }

    public function openSend(PurchaseOrderRules $rules): void
    {
        Gate::authorize('handleGoods', $this->order);
        $provider = $this->order->provider;
        $this->email = $this->order->sent_to ?? ($provider !== null ? (string) $rules->contactEmail($provider) : '');
        $this->openModal('send');
    }

    public function send(PurchaseOrderWorkflow $workflow): void
    {
        Gate::authorize('handleGoods', $this->order);
        $this->validate(['email' => ['required', 'email:rfc', 'max:255']], [], ['email' => 'correo']);
        $this->run(fn () => $workflow->send($this->order, $this->email), 'Orden enviada al proveedor.', ['email' => 'email']);
    }

    public function openReceive(): void
    {
        Gate::authorize('handleGoods', $this->order);
        $this->receive = $this->items->filter(fn (PurchaseOrderItem $item) => $item->pendingQuantity() > 0)
            ->mapWithKeys(fn (PurchaseOrderItem $item) => [$item->id => $item->pendingQuantity()])->all();
        $this->receivedOn = today()->toDateString();
        $this->documentNumber = '';
        $this->receiptObservations = '';
        $this->openModal('receive');
    }

    public function saveReceive(ReceivePurchases $receiver): void
    {
        Gate::authorize('handleGoods', $this->order);
        $this->validate([
            'receivedOn' => ['required', 'date'],
            'documentNumber' => ['nullable', 'string', 'max:50'],
            'receiptObservations' => ['nullable', 'string', 'max:1000'],
        ], [], ['receivedOn' => 'fecha', 'documentNumber' => 'factura', 'receiptObservations' => 'observación']);

        $this->run(fn () => $receiver->receiveOrder($this->order, $this->receive, $this->receivedOn, $this->documentNumber, $this->receiptObservations),
            'Recepción registrada: lo recibido quedó listo para entregar.', ['received_on' => 'receivedOn', 'moved_on' => 'receivedOn']);
    }

    // ---- Documento ----

    public function downloadPdf(): StreamedResponse
    {
        Gate::authorize('view', $this->order);
        $order = $this->order;

        return response()->streamDownload(fn () => print PurchaseOrderPdf::render($order), PurchaseOrderPdf::fileName($order), ['Content-Type' => 'application/pdf']);
    }

    public function downloadExcel(): BinaryFileResponse
    {
        Gate::authorize('view', $this->order);
        $order = $this->order;
        $rows = $this->items->map(fn (PurchaseOrderItem $item) => [
            $item->servicePoint?->code, $item->unit, $item->quantity, $item->description, $item->brand, (float) $item->unit_price,
            (float) $item->vat_rate, $item->unit_vat, $item->subtotal, $item->vat_amount, $item->total,
        ])->values()->all();
        $rows[] = [null, null, null, null, null, null, null, 'Totales', $order->subtotal, $order->vat_total, $order->total];

        return Excel::download(new ReportSheet('ORDEN DE COMPRA', "Orden de compra {$order->displayNumber()} · {$order->provider_name} · NIT {$order->provider_nit} · {$order->order_date->format('d/m/Y')}",
            ['C.U.', 'Unidad', 'Cant.', 'Descripción', 'Marca', 'Valor unitario', 'IVA %', 'IVA unitario', 'Valor total', 'IVA', 'Total'], $rows),
            'orden-compra-'.str($order->displayNumber())->slug().'.xlsx');
    }

    // ---- Soporte ----

    private function openModal(string $modal): void
    {
        $this->resetErrorBag();
        $this->modal = $modal;
    }

    /**
     * Ejecuta una acción: errores al formulario (campo mapeado) o como alerta; si todo sale bien cierra el modal.
     *
     * @param  array<string, string>  $fields
     */
    private function run(callable $action, string $success, array $fields = []): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $target = $fields[$field] ?? (str_starts_with($field, 'lines.') ? 'receive.'.substr($field, 6) : null);
                $target !== null && is_string($this->modal) ? $this->addError($target, $messages[0]) : $this->toastError($messages[0]);
            }

            return;
        }

        $this->modal = null;
        $this->refreshOrder();
        $this->toastSuccess($success);
    }

    private function refreshOrder(): void
    {
        unset($this->order, $this->items, $this->canEdit, $this->vatByRate);
    }
};
?>

@php
    $order = $this->order;
    $money = fn (int|float $value) => '$ '.number_format($value, 0, ',', '.');
    $status = $order->status;
@endphp
<div x-data>
    <x-document.header :title="'Orden de compra '.$order->displayNumber()" icon="bi-receipt"
                       :subtitle="$order->provider_name.' · '.($order->category ? $order->category.' · '.$order->period?->name.' · '.$order->recipient_group?->label() : 'Orden libre')"
                       :status="$status->label()" :status-class="$status->badgeClass()" :back="route('purchase-orders.index')">
        <x-slot:actions>
            <x-tooltip text="Descargar PDF (FO-400-28)">
                <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="downloadPdf" id="purchase-order-pdf" aria-label="Descargar PDF"><i class="bi bi-filetype-pdf"></i></button>
            </x-tooltip>
            <x-tooltip text="Descargar Excel">
                <button type="button" class="btn btn-outline-success btn-sm" wire:click="downloadExcel" id="purchase-order-excel" aria-label="Descargar Excel"><i class="bi bi-file-earmark-excel"></i></button>
            </x-tooltip>
            @can('void', $order)
                <button type="button" class="btn btn-outline-danger btn-sm" wire:click="openReason('void')" id="purchase-order-void"><i class="bi bi-x-circle"></i> Anular</button>
            @endcan
            @can('returnToDraft', $order)
                <button type="button" class="btn btn-outline-warning btn-sm" wire:click="openReason('return')" id="purchase-order-return"><i class="bi bi-arrow-counterclockwise"></i> Devolver a borrador</button>
            @endcan
            @can('review', $order)
                <button type="button" class="btn btn-primary btn-sm" id="purchase-order-review"
                        @if ($this->signs) wire:click="openSignature('review')" @else x-on:click="confirmAction({ title: 'Revisar orden', text: 'Queda lista para que la apruebe el director del proceso Administrativo.', icon: 'question', confirmButtonText: 'Sí, revisada' }).then(() => $wire.review()).catch(() => {})" @endif>
                    <i class="bi {{ $this->signs ? 'bi-pen' : 'bi-clipboard-check' }}"></i> {{ $this->signs ? 'Revisar y firmar' : 'Revisar' }}
                </button>
            @endcan
            @can('approve', $order)
                <button type="button" class="btn btn-primary btn-sm" id="purchase-order-approve"
                        @if ($this->signs) wire:click="openSignature('approve')" @else x-on:click="confirmAction({ title: 'Aprobar orden', text: 'Total {{ $money($order->total) }}. Después se envía al proveedor.', icon: 'question', confirmButtonText: 'Sí, aprobar' }).then(() => $wire.approve()).catch(() => {})" @endif>
                    <i class="bi {{ $this->signs ? 'bi-pen' : 'bi-check2-circle' }}"></i> {{ $this->signs ? 'Aprobar y firmar' : 'Aprobar' }}
                </button>
            @endcan
            @can('handleGoods', $order)
                <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="openReason('close')" id="purchase-order-close"><i class="bi bi-slash-circle"></i> Cerrar con faltantes</button>
                <button type="button" class="btn btn-outline-primary btn-sm" wire:click="openSend" id="purchase-order-send"><i class="bi bi-envelope"></i> {{ $order->sent_at ? 'Reenviar' : 'Enviar al proveedor' }}</button>
                <button type="button" class="btn btn-primary btn-sm" wire:click="openReceive" id="purchase-order-receive"><i class="bi bi-box-arrow-in-down"></i> Registrar recepción</button>
            @endcan
        </x-slot:actions>

        <x-document.section title="Proveedor" icon="bi-shop" id="purchase-order-provider-section">
            <x-document.field label="Proveedor" :value="$order->provider_name" />
            <x-document.field label="NIT" :value="$order->provider_nit" />
            <x-document.field label="Condición y plazo de pago" :value="trim(($order->payment_condition ?? '').' · '.($order->payment_term ?? ''), ' ·')" />
        </x-document.section>
        <x-document.section title="Entrega" icon="bi-truck" id="purchase-order-delivery-section">
            <x-document.field label="Fecha de la orden" :value="$order->order_date->format('d/m/Y')" />
            <x-document.field label="Sitio de entrega" :value="$order->delivery_place" />
            <x-document.field label="Tiempo de entrega" :value="$order->delivery_time" />
            @if ($this->canEdit)
                <button type="button" class="btn btn-link btn-sm px-0" wire:click="openHeader" id="purchase-order-edit-header"><i class="bi bi-pencil-square"></i> Editar encabezado</button>
            @endif
        </x-document.section>
        <x-document.section title="Trámite" icon="bi-clipboard-check" id="purchase-order-flow-section">
            @php $reviewSignature = $order->signatureFor(SignatureStep::PurchaseOrderReview); $approvalSignature = $order->signatureFor(SignatureStep::PurchaseOrderApproval); @endphp
            <x-document.field label="Revisó" :value="$order->reviewer ? $order->reviewer->fullName().' · '.$order->reviewed_at?->format('d/m/Y H:i').($reviewSignature ? ' · firmó ('.$reviewSignature->verification_code.')' : '') : null" />
            <x-document.field label="Aprobó" :value="$order->approver ? $order->approver->fullName().' · '.$order->approved_at?->format('d/m/Y H:i').($approvalSignature ? ' · firmó ('.$approvalSignature->verification_code.')' : '') : null" />
            <x-document.field label="Enviada a" :value="$order->sent_to ? $order->sent_to.' · '.$order->sent_at?->format('d/m/Y H:i') : null" />
            @if ($order->closing_reason)<x-document.field label="Motivo de cierre" :value="$order->closing_reason" />@endif
        </x-document.section>
        @if ($order->observations)
            <x-document.section title="Observaciones" icon="bi-chat-left-text">
                <x-document.field label="Observaciones" :value="$order->observations" />
            </x-document.section>
        @endif
    </x-document.header>

    <x-document.lines title="Líneas" icon="bi-list-ul">
        <x-slot:actions>
            @if ($this->canEdit)
                <button type="button" class="btn btn-outline-primary btn-sm" wire:click="openLine" id="purchase-order-add-line"><i class="bi bi-plus-lg"></i> Agregar línea</button>
            @endif
        </x-slot:actions>

        <div class="table-responsive border rounded document-lines-table">
            <table class="table align-middle" id="purchase-order-lines">
                <thead>
                    <tr>
                        <th class="col-fit">C.U.</th>
                        <th>Descripción</th>
                        <th class="col-fit">Unidad</th>
                        <th class="col-fit text-end">Cant.</th>
                        <th class="col-fit text-end">Valor unitario</th>
                        <th class="col-fit text-end">IVA</th>
                        <th class="col-fit text-end">Valor total</th>
                        <th class="col-fit text-end">Recibido</th>
                        <th class="col-fit text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->items as $item)
                        <tr wire:key="po-line-{{ $item->id }}" @class(['table-warning' => (float) $item->unit_price <= 0])>
                            <td class="text-nowrap">{{ $item->servicePoint?->code ?? '—' }}</td>
                            <td>{{ $item->description }} @if ($item->brand)<span class="small text-body-secondary">· {{ $item->brand }}</span>@endif
                                @if ($item->getAttribute('sources_count') > 0)<div class="small text-body-secondary">{{ $item->getAttribute('sources_count') }} línea(s) de requisición</div>@endif</td>
                            <td class="text-nowrap">{{ $item->unit }}</td>
                            <td class="text-end">{{ number_format($item->quantity) }}</td>
                            <td class="text-end text-nowrap">
                                {{ (float) $item->unit_price > 0 ? $money((float) $item->unit_price) : 'Sin precio' }}
                                @if ($item->list_price !== null && (float) $item->list_price !== (float) $item->unit_price)
                                    <div class="small text-body-secondary">Lista: {{ $money((float) $item->list_price) }}</div>
                                @endif
                            </td>
                            <td class="text-end text-nowrap" title="{{ number_format((float) $item->vat_rate, 0) }} % · {{ $money($item->unit_vat) }} por unidad">{{ $money($item->vat_amount) }}</td>
                            <td class="text-end text-nowrap fw-semibold">{{ $money($item->total) }}</td>
                            <td class="text-end">{{ number_format($item->received_quantity) }}
                                @if ($item->released_quantity > 0)
                                    <div class="small text-danger text-nowrap" title="{{ $item->release_reason }}">Liberado: {{ number_format($item->released_quantity) }}</div>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                @if ($item->pendingQuantity() > 0)
                                    @can('handleGoods', $order)
                                        <x-tooltip text="Liberar faltante (el proveedor no lo entregará)">
                                            <button type="button" class="btn btn-sm btn-outline-warning btn-table-icon" wire:click="openRelease({{ $item->id }})"
                                                    id="po-release-{{ $item->id }}" aria-label="Liberar faltante de {{ $item->description }}"><i class="bi bi-box-arrow-up-right"></i></button>
                                        </x-tooltip>
                                    @endcan
                                @endif
                                @if ($this->canEdit)
                                    <x-tooltip text="Cambiar precio">
                                        <button type="button" class="btn btn-sm btn-outline-primary btn-table-icon" wire:click="openPrice({{ $item->id }})" aria-label="Cambiar precio de {{ $item->description }}"><i class="bi bi-currency-dollar"></i></button>
                                    </x-tooltip>
                                    <x-tooltip text="Quitar línea">
                                        <button type="button" class="btn btn-sm btn-outline-danger btn-table-icon" aria-label="Quitar {{ $item->description }}"
                                                x-on:click="confirmAction({ title: 'Quitar línea', text: 'Lo que cubre vuelve a Por comprar.' }).then(() => $wire.removeLine({{ $item->id }})).catch(() => {})"><i class="bi bi-trash3"></i></button>
                                    </x-tooltip>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <x-document.empty-row :colspan="9" text="La orden no tiene líneas" :hint="$this->canEdit ? 'Agrégalas con el botón Agregar línea.' : null" />
                    @endforelse
                </tbody>
                @if ($this->items->isNotEmpty())
                    <tfoot>
                        <tr><td colspan="6" class="text-end fw-semibold">Subtotal</td><td class="text-end text-nowrap">{{ $money($order->subtotal) }}</td><td colspan="2"></td></tr>
                        @foreach ($this->vatByRate as $rate => $amount)
                            <tr><td colspan="6" class="text-end fw-semibold">IVA ({{ $rate }}%)</td><td class="text-end text-nowrap">{{ $money($amount) }}</td><td colspan="2"></td></tr>
                        @endforeach
                        <tr><td colspan="6" class="text-end fw-bold">TOTAL</td><td class="text-end text-nowrap fw-bold" id="purchase-order-total">{{ $money($order->total) }}</td><td colspan="2"></td></tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </x-document.lines>

    <div class="card mt-4">
        <div class="card-header"><h5 class="card-title mb-0"><i class="bi bi-clock-history me-1"></i> Historial</h5></div>
        <div class="card-body">
            <ul class="list-unstyled mb-0 small" id="purchase-order-history">
                @foreach ($order->logs()->with('creator:id,name,lastname')->latest('id')->get() as $log)
                    <li class="mb-2" wire:key="po-log-{{ $log->id }}">
                        <strong>{{ $log->action->label() }}</strong> · {{ $log->created_at?->format('d/m/Y H:i') }}
                        @if ($log->creator) · {{ $log->creator->fullName() }} @endif
                        @if ($log->comment)<div class="text-body-secondary">{{ $log->comment }}</div>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    {{-- Modales: uno a la vez según $modal. --}}
    <x-modal wire-model="modal" :title="match ($modal) {
                'header' => 'Editar encabezado', 'price' => 'Cambiar precio', 'line' => 'Agregar línea',
                'send' => 'Enviar al proveedor', 'receive' => 'Registrar recepción', 'release' => 'Liberar faltante',
                default => match ($reasonMode) { 'return' => 'Devolver a borrador', 'void' => 'Anular orden', default => 'Cerrar con faltantes' },
            }" :subtitle="'Orden '.$order->displayNumber()" icon="bi-receipt" :size="match ($modal) { 'receive' => 'xl', 'line' => 'lg', default => 'md' }">
        <div class="modal-body">
            @if ($modal === 'header')
                <div class="row g-3">
                    <div class="col-md-4"><x-forms.input name="header.order_date" id="po-header-date" label="Fecha" type="date" required /></div>
                    <div class="col-md-8"><x-forms.input name="header.delivery_place" id="po-header-place" label="Sitio de entrega" required /></div>
                    <div class="col-md-4"><x-forms.input name="header.delivery_time" id="po-header-time" label="Tiempo de entrega" /></div>
                    <div class="col-md-4"><x-forms.input name="header.payment_condition" id="po-header-condition" label="Condición de pago" /></div>
                    <div class="col-md-4"><x-forms.input name="header.payment_term" id="po-header-term" label="Plazo de pago" /></div>
                    <div class="col-12"><x-forms.textarea name="header.observations" id="po-header-observations" label="Observaciones" rows="2" /></div>
                </div>
            @elseif ($modal === 'price')
                <div class="row g-3">
                    <div class="col-md-7"><x-forms.input name="unitPrice" id="po-unit-price" label="Precio unitario (antes de IVA)" type="number" min="0" step="0.01" required /></div>
                    <div class="col-md-5"><x-forms.select name="vatRate" id="po-vat-rate" label="IVA" :options="VatRates::options()" required /></div>
                </div>
                <p class="small text-body-secondary mt-2 mb-0">El precio de la lista queda como referencia en la línea.</p>
            @elseif ($modal === 'line')
                <div class="row g-3">
                    <div class="col-md-6"><x-forms.searchable-select name="line.service_point_id" id="po-line-point" label="C.U." required :options="$this->servicePointOptions()" /></div>
                    <div class="col-md-6"><x-forms.searchable-select name="line.article_id" id="po-line-article" label="Artículo del catálogo" :options="$this->articleOptions()" placeholder="Buscar artículo…" hint="O escribe la descripción libre." /></div>
                    <div class="col-md-6"><x-forms.input name="line.description" id="po-line-description" label="Descripción libre" maxlength="255" /></div>
                    <div class="col-md-3"><x-forms.input name="line.unit" id="po-line-unit" label="Unidad" /></div>
                    <div class="col-md-3"><x-forms.input name="line.brand" id="po-line-brand" label="Marca" /></div>
                    <div class="col-md-4"><x-forms.input name="line.quantity" id="po-line-quantity" label="Cantidad" type="number" min="1" required /></div>
                    <div class="col-md-4"><x-forms.input name="line.unit_price" id="po-line-price" label="Precio (antes de IVA)" type="number" min="0" step="0.01" required /></div>
                    <div class="col-md-4"><x-forms.select name="line.vat_rate" id="po-line-vat" label="IVA" :options="VatRates::options()" required /></div>
                </div>
            @elseif ($modal === 'send')
                <x-forms.input name="email" id="po-send-email" label="Correo del proveedor" type="email" required
                               hint="Propuesto: representante de ventas del FO-300-01, si no el jefe comercial y si no el correo general. Se adjunta el PDF." />
            @elseif ($modal === 'receive')
                @error('lines')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
                <div class="table-responsive border rounded document-lines-table mb-3">
                    <table class="table align-middle mb-0" id="po-receive-lines">
                        <thead><tr><th class="col-fit">C.U.</th><th>Descripción</th><th class="col-fit text-end">Pendiente</th><th class="po-receive-quantity">Recibido</th></tr></thead>
                        <tbody>
                            @foreach ($this->items->filter(fn ($item) => isset($receive[$item->id])) as $item)
                                <tr wire:key="po-receive-{{ $item->id }}">
                                    <td>{{ $item->servicePoint?->code }}</td>
                                    <td>{{ $item->description }}</td>
                                    <td class="text-end">{{ $item->pendingQuantity() }}</td>
                                    <td class="po-receive-quantity">
                                        <input type="number" min="0" max="{{ $item->pendingQuantity() }}" wire:model="receive.{{ $item->id }}" id="po-receive-{{ $item->id }}"
                                               aria-label="Cantidad recibida de {{ $item->description }}" @class(['form-control form-control-sm text-end', 'is-invalid' => $errors->has('receive.'.$item->id)])>
                                        @error('receive.'.$item->id)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="row g-3">
                    <div class="col-md-4"><x-forms.input name="receivedOn" id="po-received-on" label="Fecha de recepción" type="date" required /></div>
                    <div class="col-md-4"><x-forms.input name="documentNumber" id="po-document" label="Factura" maxlength="50" /></div>
                    <div class="col-md-4"><x-forms.input name="receiptObservations" id="po-receipt-observations" label="Observación" /></div>
                </div>
                <p class="small text-body-secondary mt-2 mb-0">Los artículos de kardex entran al inventario. Lo recibido queda listo para entregar en las requisiciones.</p>
            @elseif ($modal === 'release')
                @php $releaseItem = $this->items->firstWhere('id', $releaseItemId); @endphp
                @if ($releaseItem)
                    <p class="small mb-3" id="po-release-summary">
                        <strong>{{ $releaseItem->description }}</strong> · C.U. {{ $releaseItem->servicePoint?->code ?? '—' }}<br>
                        Pedido {{ number_format($releaseItem->quantity) }} · recibido {{ number_format($releaseItem->received_quantity) }} ·
                        <span class="text-danger fw-semibold">se liberan {{ number_format($releaseItem->pendingQuantity()) }}</span>
                    </p>
                @endif
                <x-forms.textarea name="reason" id="po-release-reason" rows="3" required label="Motivo"
                                  hint="Lo no recibido vuelve a Por comprar: cómpralo por caja menor desde el consolidado o en otra orden. La orden sigue abierta para las demás líneas." />
            @else
                <x-forms.textarea name="reason" id="po-reason" rows="3" required
                                  :label="match ($reasonMode) { 'return' => 'Comentario', 'void' => 'Motivo de la anulación', default => 'Motivo del cierre' }"
                                  :hint="$reasonMode === 'close' ? 'Lo no recibido vuelve a Por comprar (puede comprarse por caja menor o en otra orden).' : ($reasonMode === 'void' ? 'La orden conserva su número. Lo que cubría vuelve a Por comprar.' : null)" />
            @endif
        </div>
        <x-slot:footer>
            <x-forms.modal-actions :submit="match ($modal) { 'header' => 'saveHeader', 'price' => 'savePrice', 'line' => 'saveLine', 'send' => 'send', 'receive' => 'saveReceive', 'release' => 'saveRelease', default => 'saveReason' }"
                                   :submit-label="match ($modal) { 'send' => 'Enviar', 'receive' => 'Registrar recepción', 'line' => 'Agregar', 'release' => 'Liberar faltante', default => 'Guardar' }" />
        </x-slot:footer>
    </x-modal>

    @if ($this->signs)
        <x-signature-modal :step="$this->signatureLabel()" :warning="$this->signatureWarning()" :document="$order->signatureDescription()" />
    @endif
</div>
