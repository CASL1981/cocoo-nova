<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\PriceLists;

use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Support\VatRates;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Administrative\App\Actions\SavePriceListItem;
use Modules\Administrative\App\Livewire\Forms\PriceListItemForm;
use Modules\Administrative\App\Models\PriceList;
use Modules\Administrative\App\Models\PriceListItem;

/**
 * Modal de un precio de la lista. La lista de un precio nuevo es la elegida en el panel izquierdo
 * (evento 'price-list-selected').
 *
 * Escucha `price-list-selected`, `open-price-list-item-create` y `open-price-list-item-edit`, y
 * emite `price-list-item-saved` al guardar. Solo se modifican precios de una lista activa y no
 * eliminada (PriceList::pricesEditable()); lo revisan aquí, PriceListItemPolicy y SavePriceListItem.
 */
final class PriceListItemFormModal extends Component
{
    use ManagesModal, Notifies;

    public PriceListItemForm $form;

    // Lista elegida en el panel izquierdo; solo la asigna el servidor.
    // null = aún no se ha elegido ninguna lista (no se puede agregar precios).
    #[Locked]
    public ?int $selectedPriceListId = null;

    /**
     * Recuerda la lista elegida en el panel izquierdo para asignársela a los precios nuevos.
     *
     * @param  int  $priceListId  Id de la lista seleccionada.
     */
    #[On('price-list-selected')]
    public function rememberPriceList(int $priceListId): void
    {
        $this->selectedPriceListId = $priceListId;
    }

    /**
     * Abre el modal para agregar un precio a la lista seleccionada. Autoriza `create`
     * (`price-lists-create`) y, si no hay lista elegida o sus precios están bloqueados (inactiva o
     * eliminada), avisa con un toast y no abre el modal. Se busca con withTrashed() para poder dar
     * el mensaje de bloqueo también cuando la lista está eliminada.
     */
    #[On('open-price-list-item-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', PriceListItem::class);

        $list = $this->selectedPriceListId === null ? null : PriceList::withTrashed()->find($this->selectedPriceListId);

        if ($list === null || ! $list->pricesEditable()) {
            $this->toastError($list === null ? 'Elige una lista en el panel izquierdo para agregarle precios.' : PriceList::LOCKED_MESSAGE);

            return;
        }

        $this->openModal();
    }

    /**
     * Abre el modal con el precio a editar. Autoriza `update` sobre el ítem (la Policy exige además
     * que su lista tenga los precios editables) y toma como lista la del propio ítem.
     *
     * @param  int  $itemId  Id del precio enviado por la tabla de precios.
     */
    #[On('open-price-list-item-edit')]
    public function openEdit(int $itemId): void
    {
        $item = PriceListItem::findOrFail($itemId);
        Gate::authorize('update', $item);

        $this->openModal();
        $this->selectedPriceListId = $item->price_list_id;
        $this->form->setItem($item);
    }

    /**
     * Limpia formulario y errores; conserva la lista seleccionada (depende del panel, no del modal).
     */
    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->resetErrorBag();
    }

    /**
     * Artículos activos para el select, más el del precio en edición.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function articleOptions(): array
    {
        return PriceListItemForm::articleOptions($this->form->item?->article_id);
    }

    /**
     * Tarifas de IVA de la característica `vat_rates`, más la ya guardada.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function vatOptions(): array
    {
        return VatRates::options($this->form->item?->vat_rate);
    }

    /**
     * Valida y guarda el precio. La lista es la del ítem en edición o, si es nuevo, la seleccionada
     * en el panel (`??`). SavePriceListItem vuelve a validar que la lista sea editable y que el
     * artículo no se repita en ella; esos errores se muestran bajo cada campo.
     */
    public function save(SavePriceListItem $saveItem): void
    {
        $item = $this->form->item;
        $item ? Gate::authorize('update', $item) : Gate::authorize('create', PriceListItem::class);

        $list = PriceList::withTrashed()->findOrFail($item->price_list_id ?? $this->selectedPriceListId);
        $data = $this->form->payload();

        try {
            $saveItem->execute($list, $data, $item);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError("form.{$field}", $messages[0]);
            }

            return;
        } catch (QueryException $e) {
            Log::error('administrative_price_list_items.save_failed', ['id' => $item?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar el precio. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('price-list-item-saved');
        $this->toastSuccess($item ? 'Precio actualizado' : 'Precio agregado');
        $this->closeModal();
    }

    /**
     * Vista del modal.
     */
    public function render(): View
    {
        return view('administrative::livewire.price-lists.price-list-item-form-modal');
    }
}
