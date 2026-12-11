<?php

// app/Livewire/Characteristics/CharacteristicFormModal.php

namespace App\Livewire\Characteristics;

use App\Actions\Characteristics\SaveCharacteristic;
use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Livewire\Forms\CharacteristicForm;
use App\Models\Characteristic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Modal de creación y edición de Características generales (tabla characteristics).
 *
 * Escucha: 'open-characteristic-create' (sin parámetros) y 'open-characteristic-edit'
 * (parámetro characteristicId). Emite: 'characteristic-saved' (sin parámetros) al guardar,
 * que refresca CharacteristicList. Permisos: characteristics-create / characteristics-update.
 */
class CharacteristicFormModal extends Component
{
    use ManagesModal, Notifies;

    public CharacteristicForm $form;

    /** Abre el modal vacío para crear (403 sin permiso de crear). */
    #[On('open-characteristic-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', Characteristic::class);
        $this->openModal();
    }

    /** Abre el modal con la característica cargada; 404 si no existe o está eliminada, 403 sin permiso. */
    #[On('open-characteristic-edit')]
    public function openEdit(int $characteristicId): void
    {
        $characteristic = Characteristic::findOrFail($characteristicId);
        Gate::authorize('update', $characteristic);

        $this->openModal();
        $this->form->setCharacteristic($characteristic);
    }

    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->resetErrorBag();
    }

    /**
     * Valida y guarda con SaveCharacteristic. Vuelve a autorizar (el método se puede llamar
     * sin abrir el modal). Los errores de regla de negocio de la Action se muestran en el
     * campo; un error de base de datos se registra en el log y se avisa con un toast.
     */
    public function save(SaveCharacteristic $saveCharacteristic): void
    {
        $characteristic = $this->form->characteristic;
        $characteristic ? Gate::authorize('update', $characteristic) : Gate::authorize('create', Characteristic::class);

        $data = $this->form->payload();

        try {
            $saveCharacteristic->execute($data, $characteristic);
        } catch (ValidationException $e) {
            // Regla de negocio de la acción (código en uso): se muestra en el campo del formulario.
            foreach ($e->errors() as $field => $messages) {
                $this->addError("form.{$field}", $messages[0]);
            }

            return;
        } catch (QueryException $e) {
            Log::error('characteristics.save_failed', ['id' => $characteristic?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar la característica. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('characteristic-saved');
        $this->toastSuccess($characteristic ? 'Característica actualizada' : 'Característica creada exitosamente');
        $this->closeModal();
    }

    public function render(): View
    {
        return view('livewire.characteristics.characteristic-form-modal');
    }
}
