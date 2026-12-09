<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\EvaluationCriteria;

use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Administrative\App\Actions\SaveEvaluationCriterion;
use Modules\Administrative\App\Enums\ProviderImpact;
use Modules\Administrative\App\Livewire\Forms\EvaluationCriterionForm;
use Modules\Administrative\App\Models\EvaluationCriterion;
use Throwable;

/**
 * Modal de creación y edición de los criterios de evaluación de proveedores (FO-400-37).
 *
 * Escucha `open-evaluation-criterion-create` y `open-evaluation-criterion-edit` (del listado de
 * criterios) y emite `evaluation-criterion-saved` al guardar. Permisos de la línea
 * `provider-evaluation-criteria`. La unicidad de la descripción (sin distinguir mayúsculas e
 * incluidos eliminados) la valida SaveEvaluationCriterion.
 */
final class EvaluationCriterionFormModal extends Component
{
    use ManagesModal, Notifies;

    public EvaluationCriterionForm $form;

    /**
     * Abre el modal vacío para crear un criterio. Autoriza `create` (`provider-evaluation-criteria-create`).
     */
    #[On('open-evaluation-criterion-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', EvaluationCriterion::class);
        $this->openModal();
    }

    /**
     * Abre el modal con el criterio a editar. Autoriza `update` (`provider-evaluation-criteria-update`).
     *
     * @param  int  $criterionId  Id del criterio enviado por el listado.
     */
    #[On('open-evaluation-criterion-edit')]
    public function openEdit(int $criterionId): void
    {
        $criterion = EvaluationCriterion::findOrFail($criterionId);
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
     * Métodos de seguimiento y control (característica `provider_follow_up_method`), más el ya
     * guardado en el criterio aunque se haya inactivado.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function followUpOptions(): array
    {
        return EvaluationCriterion::followUpOptions($this->form->criterion?->follow_up);
    }

    /**
     * Impactos con su puntaje del formato: "Alto (2)", "Medio (1)", "Bajo (0)".
     * Solo los de impacto Alto se reevalúan cada año (FO-400-38).
     *
     * @return array<string, string>
     */
    #[Computed]
    public function impactOptions(): array
    {
        return collect(ProviderImpact::cases())
            ->mapWithKeys(fn (ProviderImpact $impact) => [$impact->value => "{$impact->label()} ({$impact->score()})"])
            ->all();
    }

    /**
     * Valida y guarda el criterio. Reautoriza en el servidor (`update` o `create`); los errores de
     * negocio de la acción se muestran bajo cada campo y los inesperados se registran en el log.
     */
    public function save(SaveEvaluationCriterion $action): void
    {
        $criterion = $this->form->criterion;
        $criterion ? Gate::authorize('update', $criterion) : Gate::authorize('create', EvaluationCriterion::class);

        $data = $this->form->payload();

        try {
            $action->execute($data, $criterion);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError("form.{$field}", $messages[0]);
            }

            return;
        } catch (Throwable $e) {
            Log::error('administrative_evaluation_criteria.save_failed', ['id' => $criterion?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar el criterio. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('evaluation-criterion-saved');
        $this->toastSuccess($criterion ? 'Criterio actualizado' : 'Criterio creado exitosamente');
        $this->closeModal();
    }

    /**
     * Vista del modal.
     */
    public function render(): View
    {
        return view('administrative::livewire.evaluation-criteria.evaluation-criterion-form-modal');
    }
}
