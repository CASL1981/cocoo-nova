<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\PurchaseOrders;

use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Models\Provider;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Administrative\App\Actions\ManagePurchaseOrderLines;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\PurchaseOrder;

/**
 * Modal para crear una orden de compra libre (sin requisiciones): proveedor con vinculación administrativa activa y
 * observaciones. Las líneas se agregan en el detalle de la orden, que se abre al guardar.
 *
 * Escucha `open-purchase-order-create` (listado de órdenes). Permiso `purchase-orders-create`.
 * No emite eventos: al guardar navega al detalle de la orden creada.
 */
final class PurchaseOrderFormModal extends Component
{
    use ManagesModal, Notifies;

    // Proveedor elegido (int|string porque el select lo envía como texto).
    public int|string|null $providerId = null;

    public ?string $observations = null;

    /**
     * Abre el modal vacío. Autoriza `create` (`purchase-orders-create`).
     */
    #[On('open-purchase-order-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', PurchaseOrder::class);
        $this->openModal();
    }

    /**
     * Limpia proveedor, observaciones y errores al abrir o cerrar el modal.
     */
    protected function resetModalState(): void
    {
        $this->reset('providerId', 'observations');
        $this->resetErrorBag();
    }

    /**
     * Proveedores con vinculación administrativa activa (la misma lista que el proveedor
     * preferido de los artículos).
     *
     * @return array<int, string>
     */
    public function providerOptions(): array
    {
        return Article::providerOptions();
    }

    /**
     * Crea la orden libre (sin líneas) con ManagePurchaseOrderLines::createFree() y navega a su
     * detalle para agregar líneas. Reautoriza `create`; el proveedor debe estar en la lista de
     * opciones. Cualquier error de la acción se muestra bajo el campo proveedor.
     */
    public function save(ManagePurchaseOrderLines $lines): void
    {
        Gate::authorize('create', PurchaseOrder::class);
        $data = $this->validate([
            'providerId' => ['required', 'integer', Rule::in(array_keys($this->providerOptions()))],
            'observations' => ['nullable', 'string', 'max:1000'],
        ], [], ['providerId' => 'proveedor', 'observations' => 'observaciones']);

        try {
            $order = $lines->createFree(Provider::query()->findOrFail((int) $data['providerId']), $data['observations']);
        } catch (ValidationException $e) {
            $this->addError('providerId', collect($e->errors())->flatten()->first());

            return;
        }

        $this->closeModal();
        $this->redirectRoute('purchase-orders.show', $order, navigate: true);
    }

    /**
     * Vista del modal.
     */
    public function render(): View
    {
        return view('administrative::livewire.purchase-orders.purchase-order-form-modal');
    }
}
