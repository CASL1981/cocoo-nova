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
 * Modal de creación y edición del encabezado de una lista de precios.
 */
final class PriceListFormModal extends Component
{
    use ManagesModal, Notifies;

    public PriceListForm $form;

    #[On('open-price-list-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', PriceList::class);
        $this->openModal();
        $this->form->valid_from = now()->startOfYear()->toDateString();
        $this->form->valid_to = now()->endOfYear()->toDateString();
    }

    #[On('open-price-list-edit')]
    public function openEdit(int $priceListId): void
    {
        $list = PriceList::findOrFail($priceListId);
        Gate::authorize('update', $list);

        $this->openModal();
        $this->form->setList($list);
    }

    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->resetErrorBag();
    }

    /** @return array<int, string> */
    #[Computed]
    public function providerOptions(): array
    {
        return PriceList::providerOptions($this->form->list?->provider_id);
    }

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

    public function render(): View
    {
        return view('administrative::livewire.price-lists.price-list-form-modal');
    }
}
