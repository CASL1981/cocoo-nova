<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\EvaluationLevels;

use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\HumanResources\App\Actions\SaveEvaluationLevel;
use Modules\HumanResources\App\Livewire\Forms\EvaluationLevelForm;
use Modules\HumanResources\App\Models\EvaluationLevel;

/**
 * Modal de crear y editar un nivel de evaluación. Escucha open-evaluation-level-create y
 * open-evaluation-level-edit (levelId); emite evaluation-level-saved. Permisos evaluation-levels-create / -update.
 */
final class EvaluationLevelFormModal extends Component
{
    use ManagesModal, Notifies;

    public EvaluationLevelForm $form;

    // Nivel en edición (null = nuevo); solo lo asigna el servidor.
    #[Locked]
    public ?int $levelId = null;

    #[On('open-evaluation-level-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', EvaluationLevel::class);
        $this->openModal();
    }

    #[On('open-evaluation-level-edit')]
    public function openEdit(int $levelId): void
    {
        $level = EvaluationLevel::query()->findOrFail($levelId);
        Gate::authorize('update', $level);

        $this->openModal();
        $this->levelId = $level->id;
        $this->form->setLevel($level);
    }

    protected function resetModalState(): void
    {
        $this->levelId = null;
        $this->form->reset();
        $this->resetErrorBag();
    }

    public function save(SaveEvaluationLevel $saveLevel): void
    {
        $level = $this->levelId === null ? null : EvaluationLevel::query()->findOrFail($this->levelId);
        $level ? Gate::authorize('update', $level) : Gate::authorize('create', EvaluationLevel::class);

        try {
            $saveLevel->execute($this->form->payload(), $level);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(str_starts_with($field, 'form.') ? $field : "form.{$field}", $messages[0]);
            }

            return;
        } catch (QueryException $e) {
            Log::error('hr_evaluation_levels.save_failed', ['id' => $this->levelId, 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar el nivel. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('evaluation-level-saved');
        $this->toastSuccess($level ? 'Nivel actualizado' : 'Nivel creado exitosamente');
        $this->closeModal();
    }

    public function render(): View
    {
        return view('humanresources::livewire.evaluation-levels.evaluation-level-form-modal');
    }
}
