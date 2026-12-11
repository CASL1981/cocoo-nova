<?php

declare(strict_types=1);

namespace Modules\Pharmacy\App\Livewire\StockOuts;

use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Models\CharacteristicOption;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Pharmacy\App\Actions\SaveStockOut;
use Modules\Pharmacy\App\Livewire\Forms\StockOutForm;
use Modules\Pharmacy\App\Models\StockOut;

/**
 * Modal de creación y edición de agotados.
 *
 * Eventos: escucha 'open-stock-out-create' y 'open-stock-out-edit' (parámetro
 * stockOutId), que emite x-table.actions de pharmacy::pages.stock-out-index; al
 * guardar emite 'stock-out-saved' para que el listado se refresque.
 */
final class StockOutFormModal extends Component
{
    use ManagesModal, Notifies;

    public StockOutForm $form;

    /** Abre el modal vacío para un agotado nuevo (permiso stock-outs-create). */
    #[On('open-stock-out-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', StockOut::class);
        $this->openModal();
    }

    /** Abre un agotado para editarlo (permiso stock-outs-update). */
    #[On('open-stock-out-edit')]
    public function openEdit(int $stockOutId): void
    {
        $stockOut = StockOut::findOrFail($stockOutId);
        Gate::authorize('update', $stockOut);

        // El modal se abre (y resetea) antes de poblar el formulario (lección #3).
        $this->openModal();
        $this->form->setStockOut($stockOut);
    }

    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->resetErrorBag();
    }

    /**
     * Opciones activas de la característica "Clasificación de agotados" para el select del formulario, más la
     * ya guardada en el agotado aunque su opción se haya inactivado (para que el select la muestre).
     *
     * @return array<array-key, mixed>
     */
    #[Computed]
    public function classificationOptions(): array
    {
        $options = CharacteristicOption::forCharacteristicCode(StockOut::CLASSIFICATION_CHARACTERISTIC_CODE)->all();
        $saved = $this->form->stockOut?->classification;

        return $saved !== null && $saved !== '' && ! array_key_exists($saved, $options) ? [$saved => $saved, ...$options] : $options;
    }

    /**
     * Revalida el permiso, valida el formulario y guarda con SaveStockOut. Un error de base
     * de datos se registra en el log y se avisa con un toast sin cerrar el modal.
     * Guardar no reevalúa los ítems de pendientes ya registrados: solo afecta a los nuevos.
     */
    public function save(SaveStockOut $saveStockOut): void
    {
        $stockOut = $this->form->stockOut;
        $stockOut ? Gate::authorize('update', $stockOut) : Gate::authorize('create', StockOut::class);

        try {
            $saveStockOut->execute($this->form->payload(), $stockOut);
        } catch (ValidationException $e) {
            // Reglas de SaveStockOut (ej. otro agotado activo con el mismo código genérico) en su campo del formulario.
            if (! array_key_exists('generic_code', $e->errors())) {
                throw $e;
            }

            $this->addError('form.generic_code', $e->errors()['generic_code'][0]);

            return;
        } catch (QueryException $e) {
            Log::error('stock_outs.save_failed', ['id' => $stockOut?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar el agotado. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('stock-out-saved');
        $this->toastSuccess($stockOut ? 'Agotado actualizado' : 'Agotado creado exitosamente');
        $this->closeModal();
    }

    public function render(): View
    {
        return view('pharmacy::livewire.stock-outs.stock-out-form-modal');
    }
}
