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
 * Quién puede qué (RequisitionPolicy / PurchaseOrderPolicy):
 * - ver el panel: quien puede ver la requisición (el solicitante, `supply-periods-read` o su aprobador);
 * - registrar una entrega: `supply-periods-process` con la requisición En gestión o Entregada parcial;
 * - comprar por caja menor: `purchase-orders-process`;
 * - confirmar el recibido: solo el solicitante activo; registrarlo por él: `supply-periods-process`.
 *
 * Cantidades por línea (RequisitionItem):
 * - pendiente por resolver = aprobado − entregado − no entregado;
 * - entregable ya = mín(pendiente, inventario congelado + comprado recibido − entregado);
 * - por conseguir = pendiente − entregable; caja menor disponible = por conseguir − lo pedido en
 *   órdenes de compra vigentes. Ej.: aprobado 10, inventario 4, nada comprado ni entregado →
 *   entregable 4, por conseguir 6; si hay 6 en una orden vigente, caja menor disponible 0.
 *
 * @property-read Requisition $requisition
 * @property-read Collection<int, RequisitionItem> $items
 * @property-read Collection<int, Delivery> $deliveries
 * @property-read array<int, int> $pettyCashAvailable
 */
final class RequisitionDeliveryPanel extends Component
{
    use Notifies;

    // Requisición del panel; la fija la página al montar el componente.
    #[Locked]
    public int $requisitionId;

    // Registrar entrega (modal).
    public bool $showDelivery = false;

    // Fecha de la entrega (Y-m-d); openDelivery() propone hoy.
    public string $deliveredOn = '';

    public string $deliveryObservations = '';

    /**
     * Cantidad a entregar y motivo de lo no entregado, por id de línea de requisición. openDelivery()
     * propone la cantidad entregable de cada línea pendiente y sin motivo.
     *
     * @var array<int|string, array{quantity: int|string|null, reason: string|null}>
     */
    public array $lines = [];

    // Confirmar el recibido (modal): la entrega y si lo registra Administrativa por el empleado.
    public bool $showReceipt = false;

    // Entrega cuyo recibido se confirma; null = modal cerrado.
    #[Locked]
    public ?int $receiptDeliveryId = null;

    // true = Administrativa registra el recibido en nombre del empleado (observación obligatoria).
    // Lo fija el servidor en openReceipt() y saveReceipt() reautoriza según su valor.
    // Por defecto false: lo confirma el propio empleado.
    #[Locked]
    public bool $receiptOnBehalf = false;

    // Novedad del recibido (característica `requisition_receipt_issue`); vacío = sin novedad.
    public string $receiptIssue = '';

    public string $receiptObservations = '';

    // Compra por caja menor (modal): cantidades por línea, fecha, soporte, valor pagado y observación.
    public bool $showPettyCash = false;

    /**
     * Cantidad comprada por caja menor, por id de línea; openPettyCash() las inicia en 0 para que
     * el usuario escriba solo lo que compró.
     *
     * @var array<int|string, int|string|null>
     */
    public array $pettyCash = [];

    public string $pettyCashDate = '';

    // Número de la factura o recibo de la compra.
    public string $pettyCashDocument = '';

    // Valor total pagado en pesos (entero) por toda la compra, no por unidad.
    public int|string|null $pettyCashAmount = null;

    public string $pettyCashObservations = '';

    /**
     * Monta el panel para una requisición y autoriza `view` sobre ella (el solicitante, quien tenga
     * `supply-periods-read` o un aprobador de su proceso revisor).
     *
     * @param  int  $requisitionId  Id de la requisición mostrada en la página.
     */
    public function mount(int $requisitionId): void
    {
        $this->requisitionId = $requisitionId;
        Gate::authorize('view', $this->requisition);
    }

    /**
     * Requisición del panel, leída de nuevo en cada petición (se refresca con refresh()).
     */
    #[Computed]
    public function requisition(): Requisition
    {
        return Requisition::query()->findOrFail($this->requisitionId);
    }

    /**
     * Líneas con cantidad aprobada mayor que cero (las rechazadas o ajustadas a 0 no se entregan),
     * en el orden en que se registraron.
     *
     * @return Collection<int, RequisitionItem>
     */
    #[Computed]
    public function items(): Collection
    {
        return $this->requisition->items()->where('approved_quantity', '>', 0)->with('article:id,code,name,unit')->orderBy('id')->get();
    }

    /**
     * Entregas de la requisición con sus líneas, quien la registró y quien la recibió, de la más
     * antigua a la más reciente.
     *
     * @return Collection<int, Delivery>
     */
    #[Computed]
    public function deliveries(): Collection
    {
        return $this->requisition->deliveries()->with(['items.requisitionItem.article:id,name,unit', 'creator:id,name,lastname', 'receiver:id,name,lastname'])
            ->orderBy('id')->get();
    }

    /**
     * Modo de entrega configurado en Parámetros del proceso: `single` = una sola entrega por
     * requisición (lo no entregado exige motivo); cualquier otro valor permite entregas parciales.
     */
    public function singleDelivery(): bool
    {
        return app(AdministrativeSettings::class)->delivery_mode === 'single';
    }

    // ---- Registrar entrega (Administrativa) ----

    /**
     * Abre el modal de entrega. Autoriza `deliver`. Propone la fecha de hoy y, para cada línea con
     * algo pendiente, la cantidad que ya se puede entregar (deliverableQuantity).
     */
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

    /**
     * Registra la entrega con RequisitionDeliveries::deliver(): salida de kardex a nombre del
     * solicitante para los artículos de inventario y motivo para lo no entregado. Reautoriza
     * `deliver`. Los errores de la acción se ubican en la línea (`lines.{id}...`), en la fecha
     * (`delivered_on` o el `moved_on` del kardex) o, si no tienen campo, en el bloque de líneas.
     * Si deliver() devuelve null no hubo nada entregado, solo líneas marcadas como no entregadas.
     */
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

    /**
     * Fórmula por línea: máx(0, por conseguir − lo pedido en órdenes de compra vigentes).
     *
     * @return array<int, int> Lo que se puede comprar por caja menor por línea (por comprar y no pedido en una orden vigente).
     */
    #[Computed]
    public function pettyCashAvailable(): array
    {
        return app(ReceivePurchases::class)->pettyCashAvailable($this->items);
    }

    /**
     * Abre el modal de compra por caja menor. Autoriza `pettyCash` (`purchase-orders-process`).
     * Solo lista las líneas con algo disponible para caja menor, con cantidad inicial 0; si no hay
     * ninguna, avisa que lo pendiente está en una orden vigente (hay que liberar su faltante).
     */
    public function openPettyCash(): void
    {
        Gate::authorize('pettyCash', PurchaseOrder::class);

        $this->pettyCash = collect($this->pettyCashAvailable)->filter(fn (int $quantity) => $quantity > 0)->map(fn () => 0)->all();

        if ($this->pettyCash === []) {
            $this->toastError('No hay nada por comprar fuera de una orden de compra vigente: si el proveedor no entregará, libera el faltante de esa línea en la orden de compra.');

            return;
        }

        $this->pettyCashDate = CarbonImmutable::today()->toDateString();
        $this->reset('pettyCashDocument', 'pettyCashAmount', 'pettyCashObservations');
        $this->resetErrorBag();
        $this->showPettyCash = true;
    }

    /**
     * Registra la compra por caja menor con ReceivePurchases::pettyCash(): un solo soporte y valor
     * total para todas las líneas; lo comprado queda como recibido y listo para entregar (y, si el
     * artículo maneja kardex, entra al inventario). Reautoriza `pettyCash`. Los errores de la acción
     * se ubican en la línea (`lines.{id}` → `pettyCash.{id}`), la fecha, el soporte o el valor.
     */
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

    /**
     * El empleado confirma el recibido conforme (sin novedad). Autoriza `confirmReceipt` (solo el
     * solicitante activo). La entrega debe pertenecer a esta requisición (si no, 404); que esté
     * pendiente de confirmar lo valida la acción.
     *
     * @param  int  $deliveryId  Id de la entrega a confirmar.
     */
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

    /**
     * Modal del recibido: con novedad (el empleado) o registrado por Administrativa (`$onBehalf`).
     * Autoriza `confirmReceipt` (el solicitante) o, si es en su nombre, `manage`
     * (`supply-periods-process`). La entrega debe ser de esta requisición (si no, 404).
     *
     * @param  int  $deliveryId  Id de la entrega.
     * @param  bool  $onBehalf  Por defecto false: lo abre el propio empleado para reportar una novedad.
     */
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

    /**
     * Guarda el recibido del modal. Reautoriza igual que openReceipt(). Si lo registra el empleado,
     * la novedad es obligatoria (para el recibido conforme existe confirmReceipt()); si lo registra
     * Administrativa, la novedad es opcional. La acción exige la observación siempre que haya
     * novedad o que lo registre Administrativa. Los errores de la
     * acción se muestran en la novedad (`issue`) o, en cualquier otro caso, en la observación.
     */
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

    /**
     * Descarta los datos calculados para releerlos y avisa a la página (`requisition-updated`) para
     * que actualice el estado del encabezado (En gestión → Entregada parcial → Entregada → Recibida).
     */
    private function refresh(): void
    {
        unset($this->requisition, $this->items, $this->deliveries, $this->pettyCashAvailable);
        $this->dispatch('requisition-updated');
    }

    /**
     * Vista del panel con las listas de motivos de no entrega y de novedades del recibido
     * (características `requisition_not_delivered_reason` y `requisition_receipt_issue`).
     */
    public function render(): View
    {
        return view('administrative::livewire.requisitions.requisition-delivery-panel', [
            'reasonOptions' => RequisitionItem::notDeliveredReasonOptions(),
            'issueOptions' => Delivery::receiptIssueOptions(),
        ]);
    }
}
