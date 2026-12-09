<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\EvaluationCriteria;

use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Administrative\App\Actions\SaveReevaluationCriterion;
use Modules\Administrative\App\Livewire\Forms\ReevaluationCriterionForm;
use Modules\Administrative\App\Models\ReevaluationCriterion;
use Throwable;

/**
 * Modal de creación y edición de los criterios de reevaluación de proveedores (FO-400-38).
 *
 * Escucha `open-reevaluation-criterion-create` y `open-reevaluation-criterion-edit` y emite
 * `reevaluation-criterion-saved` al guardar. Usa la misma línea de permisos que los criterios
 * FO-400-37 (`provider-evaluation-criteria`). La regla "los pesos activos suman 100" no se exige
 * al guardar un criterio: la exige ReevaluationWorkflow al crear una reevaluación.
 */
final class ReevaluationCriterionFormModal extends Component
{
    use ManagesModal, Notifies;

    public ReevaluationCriterionForm $form;

    /**
     * Abre el modal vacío para crear un criterio. Autoriza `create`.
     *
     * Propone como orden el siguiente al mayor existente (incluidos eliminados, para no repetir
     * un número usado): ej. si el último es 7, sugiere 8. El `(int)` convierte el null de una tabla
     * vacía en 0, así el primer criterio queda con orden 1.
     */
    #[On('open-reevaluation-criterion-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', ReevaluationCriterion::class);
        $this->openModal();
        $this->form->sort_order = (int) ReevaluationCriterion::withTrashed()->max('sort_order') + 1;
    }

    /**
     * Abre el modal con el criterio a editar. Autoriza `update`.
     *
     * @param  int  $criterionId  Id del criterio enviado por el listado.
     */
    #[On('open-reevaluation-criterion-edit')]
    public function openEdit(int $criterionId): void
    {
        $criterion = ReevaluationCriterion::findOrFail($criterionId);
        Gate::authorize('update', $criterion);

        // El modal se abre (y resetea) antes de poblar el formulario (lección #3).
        $this->openModal();
        $this->form->setCriterion($criterion);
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
     * Valida y guarda el criterio. Reautoriza en el servidor (`update` o `create`); la acción valida
     * además que las escalas vayan de menor a mayor (bajo < medio < alto) y ese error se muestra
     * bajo el campo correspondiente.
     */
    public function save(SaveReevaluationCriterion $action): void
    {
        $criterion = $this->form->criterion;
        $criterion ? Gate::authorize('update', $criterion) : Gate::authorize('create', ReevaluationCriterion::class);

        $data = $this->form->payload();

        try {
            $action->execute($data, $criterion);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError("form.{$field}", $messages[0]);
            }

            return;
        } catch (Throwable $e) {
            Log::error('administrative_reevaluation_criteria.save_failed', ['id' => $criterion?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar el criterio. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('reevaluation-criterion-saved');
        $this->toastSuccess($criterion ? 'Criterio actualizado' : 'Criterio creado exitosamente');
        $this->closeModal();
    }

    /**
     * Vista del modal.
     */
    public function render(): View
    {
        return view('administrative::livewire.evaluation-criteria.reevaluation-criterion-form-modal');
    }
}
