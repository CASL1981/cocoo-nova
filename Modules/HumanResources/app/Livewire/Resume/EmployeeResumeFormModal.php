<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Resume;

use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\HumanResources\App\Models\Employee;

/**
 * Modal de crear y editar una línea de la hoja de vida. La subclase declara su Form ($form), el modelo, el prefijo de
 * eventos y cómo llena el formulario y guarda (con su Action). Escucha open-{prefix}-create y open-{prefix}-edit y,
 * al guardar, emite {prefix}-saved para que la pestaña se refresque.
 *
 * @property-read Employee $employee
 * @property-read bool $canViewSensitive
 */
abstract class EmployeeResumeFormModal extends Component
{
    use ManagesModal, Notifies;

    // Empleado de la hoja de vida; lo fija la pestaña al montar el modal.
    #[Locked]
    public int $employeeId;

    // Línea en edición (null = nueva); solo la asigna el servidor.
    #[Locked]
    public ?int $lineId = null;

    public function mount(int $employeeId): void
    {
        $this->employeeId = $employeeId;
    }

    /** @return class-string<Model> */
    abstract protected function lineClass(): string;

    abstract protected function eventPrefix(): string;

    /** Etiqueta en singular para los avisos (ej. "Familiar"). */
    abstract protected function label(): string;

    abstract protected function fillForm(Model $line): void;

    /**
     * Valida el formulario y guarda con la Action; devuelve la línea guardada.
     *
     * @throws ValidationException
     * @throws QueryException
     */
    abstract protected function persist(?Model $line): Model;

    abstract protected function resetForm(): void;

    /** @return array<string, string> */
    protected function getListeners(): array
    {
        return [
            'open-'.$this->eventPrefix().'-create' => 'openCreate',
            'open-'.$this->eventPrefix().'-edit' => 'openEdit',
        ];
    }

    #[Computed]
    public function employee(): Employee
    {
        return Employee::query()->findOrFail($this->employeeId);
    }

    #[Computed]
    public function canViewSensitive(): bool
    {
        return Gate::allows('viewSensitive', Employee::class);
    }

    public function openCreate(): void
    {
        Gate::authorize('create', [$this->lineClass(), $this->employee]);

        $this->openModal();
    }

    public function openEdit(int $lineId): void
    {
        $line = $this->findLine($lineId);
        Gate::authorize('update', $line);

        $this->openModal();
        $this->lineId = $line->getKey();
        $this->fillForm($line);
    }

    public function save(): void
    {
        $line = $this->lineId === null ? null : $this->findLine($this->lineId);
        $line ? Gate::authorize('update', $line) : Gate::authorize('create', [$this->lineClass(), $this->employee]);

        try {
            $this->persist($line);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(str_starts_with($field, 'form.') || $field === 'employee' ? $field : "form.{$field}", $messages[0]);
            }

            return;
        } catch (QueryException $e) {
            Log::error('hr_resume.save_failed', ['class' => $this->lineClass(), 'id' => $this->lineId, 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch($this->eventPrefix().'-saved');
        $this->toastSuccess($line ? $this->label().' actualizado' : $this->label().' agregado exitosamente');
        $this->closeModal();
    }

    protected function resetModalState(): void
    {
        $this->lineId = null;
        $this->resetForm();
        $this->resetErrorBag();
    }

    /** Línea del empleado (no eliminada); otra línea o de otro empleado → 404. */
    private function findLine(int $lineId): Model
    {
        $class = $this->lineClass();

        return $class::query()->where('employee_id', $this->employeeId)->findOrFail($lineId);
    }
}
