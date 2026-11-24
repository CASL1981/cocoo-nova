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
 */
final class PriceListItemFormModal extends Component
{
    use ManagesModal, Notifies;

    public PriceListItemForm $form;

    // Lista elegida en el panel izquierdo; solo la asigna el servidor.
    #[Locked]
    public ?int $selectedPriceListId = null;

    #[On('price-list-selected')]
    public function rememberPriceList(int $priceListId): void
    {
        $this->selectedPriceListId = $priceListId;
    }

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

    #[On('open-price-list-item-edit')]
    public function openEdit(int $itemId): void
    {
        $item = PriceListItem::findOrFail($itemId);
        Gate::authorize('update', $item);

        $this->openModal();
        $this->selectedPriceListId = $item->price_list_id;
        $this->form->setItem($item);
    }

    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->resetErrorBag();
    }

    /** @return array<int, string> */
    #[Computed]
    public function articleOptions(): array
    {
        return PriceListItemForm::articleOptions($this->form->item?->article_id);
    }

    /** @return array<string, string> */
    #[Computed]
    public function vatOptions(): array
    {
        return VatRates::options($this->form->item?->vat_rate);
    }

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

    public function render(): View
    {
        return view('administrative::livewire.price-lists.price-list-item-form-modal');
    }
}
