<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\PriceLists;

use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Administrative\App\Actions\SavePriceList;
use Modules\Administrative\App\Livewire\Forms\PriceListForm;
use Modules\Administrative\App\Models\PriceList;

/**
 * Modal de creación y edición del encabezado de una lista de precios (proveedor, nombre y vigencia).
 *
 * Escucha `open-price-list-create` y `open-price-list-edit` (del panel de listas) y emite
 * `price-list-saved` con el id guardado, para que el panel la seleccione. Permisos de la línea
 * `price-lists` vía PriceListPolicy.
 */
final class PriceListFormModal extends Component
{
    use ManagesModal, Notifies;

    public PriceListForm $form;

    /**
     * Abre el modal para crear una lista. Autoriza `create` (`price-lists-create`).
     * Propone por defecto la vigencia del año calendario en curso (01/01 a 31/12), porque los
     * proveedores suelen fijar precios por año.
     */
    #[On('open-price-list-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', PriceList::class);
        $this->openModal();
        $this->form->valid_from = now()->startOfYear()->toDateString();
        $this->form->valid_to = now()->endOfYear()->toDateString();
    }

    /**
     * Abre el modal con el encabezado de la lista. Autoriza `update` (`price-lists-update`).
     *
     * @param  int  $priceListId  Id de la lista enviada por el panel.
     */
    #[On('open-price-list-edit')]
    public function openEdit(int $priceListId): void
    {
        $list = PriceList::findOrFail($priceListId);
        Gate::authorize('update', $list);

        $this->openModal();
        $this->form->setList($list);
    }

    /**
     * Limpia formulario y errores al abrir o cerrar el modal.
     */
    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->resetErrorBag();
    }

    /**
     * Proveedores con vinculación administrativa activa, más el ya guardado en la lista.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function providerOptions(): array
    {
        return PriceList::providerOptions($this->form->list?->provider_id);
    }

    /**
     * Valida y guarda el encabezado. Reautoriza en el servidor; el cruce de vigencias con otra lista
     * activa del mismo proveedor lo rechaza SavePriceList y se muestra bajo el campo. Solo los
     * errores de base de datos (QueryException) se registran en el log.
     */
    public function save(SavePriceList $savePriceList): void
    {
        $list = $this->form->list;
        $list ? Gate::authorize('update', $list) : Gate::authorize('create', PriceList::class);

        $data = $this->form->payload();

        try {
            $saved = $savePriceList->execute($data, $list);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError("form.{$field}", $messages[0]);
            }

            return;
        } catch (QueryException $e) {
            Log::error('administrative_price_lists.save_failed', ['id' => $list?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar la lista. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('price-list-saved', priceListId: $saved->id);
        $this->toastSuccess($list ? 'Lista actualizada' : 'Lista creada exitosamente');
        $this->closeModal();
    }

    /**
     * Vista del modal.
     */
    public function render(): View
    {
        return view('administrative::livewire.price-lists.price-list-form-modal');
    }
}
