<?php

// app/Livewire/Characteristics/CharacteristicOptionFormModal.php

namespace App\Livewire\Characteristics;

use App\Actions\Characteristics\SaveCharacteristicOption;
use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Livewire\Forms\CharacteristicOptionForm;
use App\Models\Characteristic;
use App\Models\CharacteristicOption;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Modal de creación y edición de opciones de una Característica general (tabla characteristic_options).
 *
 * Escucha: 'characteristic-selected' (parámetro characteristicId) para recordar la característica
 * activa; 'open-characteristic-option-create' (characteristicId opcional) y
 * 'open-characteristic-option-edit' (parámetro optionId).
 * Emite: 'characteristic-option-saved' (sin parámetros), que refresca CharacteristicOptionList.
 * Permisos: los de la línea characteristics (misma Policy que el padre, más parentIsActive al editar).
 */
class CharacteristicOptionFormModal extends Component
{
    use ManagesModal, Notifies;

    public CharacteristicOptionForm $form;

    // Característica elegida en el panel izquierdo; solo la asigna el servidor.
    #[Locked]
    public ?int $selectedCharacteristicId = null;

    /** Guarda la característica que el usuario eligió en el panel izquierdo. */
    #[On('characteristic-selected')]
    public function rememberCharacteristic(int $characteristicId): void
    {
        $this->selectedCharacteristicId = $characteristicId;
    }

    /**
     * El botón Agregar estándar no envía parámetros: se usa la característica activa del panel izquierdo
     * (o la indicada), que debe existir sin eliminar.
     * Sin característica válida no abre el modal: muestra un toast de error.
     * Una característica Inactiva (no eliminada) sí admite opciones nuevas.
     */
    #[On('open-characteristic-option-create')]
    public function openCreate(?int $characteristicId = null): void
    {
        Gate::authorize('create', CharacteristicOption::class);

        $characteristicId ??= $this->selectedCharacteristicId;

        if ($characteristicId === null || ! Characteristic::whereKey($characteristicId)->exists()) {
            $this->toastError('Elige una característica activa en el panel Características para agregarle opciones.');

            return;
        }

        $this->openModal();
        $this->form->characteristicId = $characteristicId;
    }

    /** Abre la opción para editar; 404 si no existe o está eliminada, 403 si la Policy lo niega (ej. padre eliminado). */
    #[On('open-characteristic-option-edit')]
    public function openEdit(int $optionId): void
    {
        $option = CharacteristicOption::findOrFail($optionId);
        Gate::authorize('update', $option);

        $this->openModal();
        $this->form->setOption($option);
    }

    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->resetErrorBag();
    }

    /**
     * Valida y guarda con SaveCharacteristicOption. La característica padre va en el payload
     * (form.characteristicId); un error de base de datos se registra y se avisa con un toast.
     */
    public function save(SaveCharacteristicOption $saveOption): void
    {
        $option = $this->form->option;
        $option ? Gate::authorize('update', $option) : Gate::authorize('create', CharacteristicOption::class);

        try {
            $saveOption->execute($this->form->payload(), $option);
        } catch (QueryException $e) {
            Log::error('characteristic_options.save_failed', ['id' => $option?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar la opción. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('characteristic-option-saved');
        $this->toastSuccess($option ? 'Opción actualizada' : 'Opción creada exitosamente');
        $this->closeModal();
    }

    public function render(): View
    {
        return view('livewire.characteristics.characteristic-option-form-modal');
    }
}
