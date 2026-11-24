<?php

declare(strict_types=1);

namespace App\Livewire\Holidays;

use App\Actions\Holidays\SaveHoliday;
use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Livewire\Forms\HolidayForm;
use App\Models\Holiday;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Modal de creación y edición de festivos.
 */
final class HolidayFormModal extends Component
{
    use ManagesModal, Notifies;

    public HolidayForm $form;

    #[On('open-holiday-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', Holiday::class);
        $this->openModal();
    }

    #[On('open-holiday-edit')]
    public function openEdit(int $holidayId): void
    {
        $holiday = Holiday::findOrFail($holidayId);
        Gate::authorize('update', $holiday);

        // El modal se abre (y resetea) antes de poblar el formulario (lección #3).
        $this->openModal();
        $this->form->setHoliday($holiday);
    }

    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->resetErrorBag();
    }

    public function save(SaveHoliday $saveHoliday): void
    {
        $holiday = $this->form->holiday;
        $holiday ? Gate::authorize('update', $holiday) : Gate::authorize('create', Holiday::class);

        $data = $this->form->payload();

        try {
            $saveHoliday->execute($data, $holiday);
        } catch (QueryException $e) {
            Log::error('holidays.save_failed', ['id' => $holiday?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar el festivo. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('holiday-saved');
        $this->toastSuccess($holiday ? 'Festivo actualizado' : 'Festivo creado exitosamente');
        $this->closeModal();
    }

    public function render(): View
    {
        return view('livewire.holidays.holiday-form-modal');
    }
}
