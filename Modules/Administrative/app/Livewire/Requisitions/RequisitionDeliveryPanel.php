<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\Requisitions;

use App\Livewire\Concerns\Notifies;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Administrative\App\Actions\ReceivePurchases;
use Modules\Administrative\App\Actions\RequisitionDeliveries;
use Modules\Administrative\App\Models\Delivery;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Settings\AdministrativeSettings;

/**
 * Panel de entrega de una requisición en gestión (paso 9), dentro del detalle de la requisición: estado de
 * entrega de cada línea, las entregas con su recibido y los modales para registrar una entrega (Administrativa)
 * y confirmar el recibido (el empleado, o Administrativa por él con observación). Avisa a la página con
 * 'requisition-updated' para que refresque el estado del encabezado.
 *
 * @property-read Requisition $requisition
 * @property-read Collection<int, RequisitionItem> $items
 * @property-read Collection<int, Delivery> $deliveries
 * @property-read array<int, int> $pettyCashAvailable
 */
final class RequisitionDeliveryPanel extends Component
{
    use Notifies;

    #[Locked]
    public int $requisitionId;

    // Registrar entrega (modal).
    public bool $showDelivery = false;

    public string $deliveredOn = '';

    public string $deliveryObservations = '';

    /** @var array<int|string, array{quantity: int|string|null, reason: string|null}> */
    public array $lines = [];

    // Confirmar el recibido (modal): la entrega y si lo registra Administrativa por el empleado.
    public bool $showReceipt = false;

    #[Locked]
    public ?int $receiptDeliveryId = null;

    #[Locked]
    public bool $receiptOnBehalf = false;

    public string $receiptIssue = '';

    public string $receiptObservations = '';

    // Compra por caja menor (modal): cantidades por línea, fecha, soporte, valor pagado y observación.
    public bool $showPettyCash = false;

    /** @var array<int|string, int|string|null> */
    public array $pettyCash = [];

    public string $pettyCashDate = '';

    public string $pettyCashDocument = '';

    public int|string|null $pettyCashAmount = null;

    public string $pettyCashObservations = '';

    public function mount(int $requisitionId): void
    {
        $this->requisitionId = $requisitionId;
        Gate::authorize('view', $this->requisition);
    }

    #[Computed]
    public function requisition(): Requisition
    {
        return Requisition::query()->findOrFail($this->requisitionId);
    }

    /** @return Collection<int, RequisitionItem> */
    #[Computed]
    public function items(): Collection
    {
        return $this->requisition->items()->where('approved_quantity', '>', 0)->with('article:id,code,name,unit')->orderBy('id')->get();
    }

    /** @return Collection<int, Delivery> */
    #[Computed]
    public function deliveries(): Collection
    {
        return $this->requisition->deliveries()->with(['items.requisitionItem.article:id,name,unit', 'creator:id,name,lastname', 'receiver:id,name,lastname'])
            ->orderBy('id')->get();
    }

    public function singleDelivery(): bool
    {
        return app(AdministrativeSettings::class)->delivery_mode === 'single';
    }

    // ---- Registrar entrega (Administrativa) ----

    public function openDelivery(): void
    {
        Gate::authorize('deliver', $this->requisition);

        $this->deliveredOn = CarbonImmutable::today()->toDateString();
        $this->deliveryObservations = '';
        $this->lines = $this->items->filter(fn (RequisitionItem $item) => $item->remainingQuantity() > 0)
            ->mapWithKeys(fn (RequisitionItem $item) => [$item->id => ['quantity' => $item->deliverableQuantity(), 'reason' => null]])->all();
        $this->resetErrorBag();
        $this->showDelivery = true;
    }

    public function saveDelivery(RequisitionDeliveries $deliveries): void
    {
        Gate::authorize('deliver', $this->requisition);
        $this->validate([
            'deliveredOn' => ['required', 'date'],
            'deliveryObservations' => ['nullable', 'string', 'max:1000'],
        ], [], ['deliveredOn' => 'fecha de entrega', 'deliveryObservations' => 'observación']);

        try {
            $delivery = $deliveries->deliver($this->requisition, $this->lines, $this->deliveredOn, $this->deliveryObservations);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(match (true) {
                    str_starts_with($field, 'lines.') => $field,
                    $field === 'delivered_on', $field === 'moved_on' => 'deliveredOn',
                    default => 'lines',
                }, $messages[0]);
            }

            return;
        }

        $this->showDelivery = false;
        $this->refresh();
        $this->toastSuccess($delivery !== null ? 'Entrega registrada: el empleado recibió el aviso para confirmar el recibido.' : 'Líneas marcadas como no entregadas.');
    }

    // ---- Compra por caja menor (paso 10) ----

    /** @return array<int, int> Lo que se puede comprar por caja menor por línea (por comprar y no pedido en una orden vigente). */
    #[Computed]
    public function pettyCashAvailable(): array
    {
        return app(ReceivePurchases::class)->pettyCashAvailable($this->items);
    }

    public function openPettyCash(): void
    {
        Gate::authorize('pettyCash', PurchaseOrder::class);

        $this->pettyCash = collect($this->pettyCashAvailable)->filter(fn (int $quantity) => $quantity > 0)->map(fn () => 0)->all();

        if ($this->pettyCash === []) {
            $this->toastError('No hay nada por comprar fuera de una orden de compra vigente: si el proveedor no entregará, cierra la orden con faltantes.');

            return;
        }

        $this->pettyCashDate = CarbonImmutable::today()->toDateString();
        $this->reset('pettyCashDocument', 'pettyCashAmount', 'pettyCashObservations');
        $this->resetErrorBag();
        $this->showPettyCash = true;
    }

    public function savePettyCash(ReceivePurchases $receiver): void
    {
        Gate::authorize('pettyCash', PurchaseOrder::class);
        $this->validate([
            'pettyCashDate' => ['required', 'date'],
            'pettyCashDocument' => ['required', 'string', 'max:50'],
            'pettyCashAmount' => ['required', 'integer', 'min:1'],
            'pettyCashObservations' => ['nullable', 'string', 'max:1000'],
        ], [], ['pettyCashDate' => 'fecha', 'pettyCashDocument' => 'factura o recibo', 'pettyCashAmount' => 'valor pagado', 'pettyCashObservations' => 'observación']);

        try {
            $receiver->pettyCash($this->requisition, $this->pettyCash, $this->pettyCashDate, $this->pettyCashDocument, $this->pettyCashAmount, $this->pettyCashObservations);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(match (true) {
                    str_starts_with($field, 'lines.') => 'pettyCash.'.substr($field, 6),
                    $field === 'received_on', $field === 'moved_on' => 'pettyCashDate',
                    $field === 'document_number' => 'pettyCashDocument',
                    $field === 'amount_paid' => 'pettyCashAmount',
                    default => 'lines',
                }, $messages[0]);
            }

            return;
        }

        $this->showPettyCash = false;
        $this->refresh();
        $this->toastSuccess('Compra por caja menor registrada: quedó lista para entregar.');
    }

    // ---- Recibido ----

    /** El empleado confirma el recibido conforme (sin novedad). */
    public function confirmReceipt(int $deliveryId, RequisitionDeliveries $deliveries): void
    {
        Gate::authorize('confirmReceipt', $this->requisition);
        $delivery = $this->deliveries->firstWhere('id', $deliveryId) ?? abort(404);

        try {
            $deliveries->confirmReceipt($delivery);
        } catch (ValidationException $e) {
            $this->toastError(collect($e->errors())->flatten()->first());

            return;
        }

        $this->refresh();
        $this->toastSuccess('Recibido confirmado.');
    }

    /** Modal del recibido: con novedad (el empleado) o registrado por Administrativa (`$onBehalf`). */
    public function openReceipt(int $deliveryId, bool $onBehalf = false): void
    {
        Gate::authorize($onBehalf ? 'manage' : 'confirmReceipt', $onBehalf ? Requisition::class : $this->requisition);
        $this->deliveries->firstWhere('id', $deliveryId) ?? abort(404);

        $this->receiptDeliveryId = $deliveryId;
        $this->receiptOnBehalf = $onBehalf;
        $this->receiptIssue = '';
        $this->receiptObservations = '';
        $this->resetErrorBag();
        $this->showReceipt = true;
    }

    public function saveReceipt(RequisitionDeliveries $deliveries): void
    {
        Gate::authorize($this->receiptOnBehalf ? 'manage' : 'confirmReceipt', $this->receiptOnBehalf ? Requisition::class : $this->requisition);
        $delivery = $this->deliveries->firstWhere('id', $this->receiptDeliveryId) ?? abort(404);
        $this->validate([
            'receiptIssue' => ['nullable', 'string', 'max:100'],
            'receiptObservations' => ['nullable', 'string', 'max:1000'],
        ], [], ['receiptIssue' => 'novedad', 'receiptObservations' => 'observación']);

        // El empleado abre este modal para registrar una novedad: es obligatoria.
        if (! $this->receiptOnBehalf && blank($this->receiptIssue)) {
            $this->addError('receiptIssue', 'Elige la novedad del recibido.');

            return;
        }

        try {
            $deliveries->confirmReceipt($delivery, $this->receiptIssue, $this->receiptObservations, $this->receiptOnBehalf);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field === 'issue' ? 'receiptIssue' : 'receiptObservations', $messages[0]);
            }

            return;
        }

        $this->showReceipt = false;
        $this->refresh();
        $this->toastSuccess($this->receiptOnBehalf ? 'Recibido registrado por el empleado.' : 'Recibido con novedad registrado: Administrativa recibió el aviso.');
    }

    private function refresh(): void
    {
        unset($this->requisition, $this->items, $this->deliveries, $this->pettyCashAvailable);
        $this->dispatch('requisition-updated');
    }

    public function render(): View
    {
        return view('administrative::livewire.requisitions.requisition-delivery-panel', [
            'reasonOptions' => RequisitionItem::notDeliveredReasonOptions(),
            'issueOptions' => Delivery::receiptIssueOptions(),
        ]);
    }
}
