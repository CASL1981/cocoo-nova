<?php

declare(strict_types=1);

namespace App\Livewire\EconomicActivities;

use App\Actions\EconomicActivities\SaveEconomicActivity;
use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Livewire\Forms\EconomicActivityForm;
use App\Models\EconomicActivity;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Modal de creación y edición de actividades económicas CIIU.
 */
final class EconomicActivityFormModal extends Component
{
    use ManagesModal, Notifies;

    public EconomicActivityForm $form;

    #[On('open-economic-activity-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', EconomicActivity::class);
        $this->openModal();
    }

    #[On('open-economic-activity-edit')]
    public function openEdit(int $activityId): void
    {
        $activity = EconomicActivity::findOrFail($activityId);
        Gate::authorize('update', $activity);

        // El modal se abre (y resetea) antes de poblar el formulario (lección #3).
        $this->openModal();
        $this->form->setActivity($activity);
    }

    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->resetErrorBag();
    }

    public function save(SaveEconomicActivity $saveActivity): void
    {
        $activity = $this->form->activity;
        $activity ? Gate::authorize('update', $activity) : Gate::authorize('create', EconomicActivity::class);

        $data = $this->form->payload();

        try {
            $saveActivity->execute($data, $activity);
        } catch (ValidationException $e) {
            // Regla de la acción (código bloqueado por estar en uso): se muestra en el campo.
            foreach ($e->errors() as $field => $messages) {
                $this->addError("form.{$field}", $messages[0]);
            }

            return;
        } catch (QueryException $e) {
            Log::error('economic_activities.save_failed', ['id' => $activity?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar la actividad. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('economic-activity-saved');
        $this->toastSuccess($activity ? 'Actividad actualizada' : 'Actividad creada exitosamente');
        $this->closeModal();
    }

    public function render(): View
    {
        return view('livewire.economic-activities.economic-activity-form-modal');
    }
}
