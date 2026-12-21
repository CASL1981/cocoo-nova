<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Contracts;

use App\Enums\GeographicLevel;
use App\Enums\Status;
use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Models\GeographicLocation;
use App\Models\ServicePoint;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\HumanResources\App\Actions\ContractWorkflow;
use Modules\HumanResources\App\Enums\ContractStatus;
use Modules\HumanResources\App\Livewire\Forms\ContractForm;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Modal de crear y editar un contrato de trabajo. Escucha open-contract-create (employeeId opcional: desde Empleados
 * llega el empleado y no se cambia) y open-contract-edit (contractId); emite contract-saved. Escribe con
 * ContractWorkflow. Al elegir el empleado propone su cargo, su sede y su ciudad de residencia.
 */
final class ContractFormModal extends Component
{
    use ManagesModal, Notifies;

    public ContractForm $form;

    // Contrato en edición (null = nuevo); solo lo asigna el servidor.
    #[Locked]
    public ?int $contractId = null;

    // El empleado llegó fijado desde Empleados (no se cambia en el modal).
    #[Locked]
    public bool $employeeFixed = false;

    #[On('open-contract-create')]
    public function openCreate(?int $employeeId = null): void
    {
        Gate::authorize('create', Contract::class);
        $this->openModal();
        $this->form->withSalary = true;

        if ($employeeId !== null) {
            $employee = Employee::query()->findOrFail($employeeId);

            if (! $employee->isActive() || $employee->hasActiveContract()) {
                $this->closeModal();
                $this->toastError($employee->isActive() ? 'El empleado ya tiene un contrato activo.' : 'El empleado no está activo.');

                return;
            }

            $this->employeeFixed = true;
            $this->form->proposeFrom($employee);
        }
    }

    #[On('open-contract-edit')]
    public function openEdit(int $contractId): void
    {
        $contract = Contract::query()->findOrFail($contractId);

        // El terminado no se edita: se avisa en vez de responder 403 (el botón Editar del listado no conoce el estado).
        if (! $contract->isActive()) {
            $this->toastError('El contrato está terminado: solo se consulta.');

            return;
        }

        Gate::authorize('update', $contract);

        $this->openModal();
        $this->contractId = $contract->id;
        $this->employeeFixed = true;
        $this->form->withSalary = Gate::allows('viewSalary', Contract::class);
        $this->form->setContract($contract);

        if (! $this->form->withSalary) {
            $this->form->salary = null;
        }
    }

    protected function resetModalState(): void
    {
        $this->contractId = null;
        $this->employeeFixed = false;
        $this->form->reset();
        $this->resetErrorBag();
    }

    /** Al elegir el empleado (crear desde Contratos) se proponen su cargo, sede y ciudad. */
    public function updatedFormEmployeeId(): void
    {
        $employee = $this->employeeFixed ? null : Employee::query()->find((int) $this->form->employee_id);

        if ($employee !== null) {
            $this->form->proposeFrom($employee);
        }
    }

    /**
     * Al cambiar el cargo se proponen sus funciones si las labores siguen vacías o iguales a las del cargo anterior
     * (no se pisa lo que el usuario ya ajustó).
     */
    public function updatingFormPositionId(mixed $value): void
    {
        $previous = ContractForm::positionFunctions($this->form->position_id === '' ? null : (int) $this->form->position_id);

        if (trim($this->form->functions) === '' || trim($this->form->functions) === trim($previous)) {
            $this->form->functions = ContractForm::positionFunctions(is_numeric($value) ? (int) $value : null);
        }
    }

    /** Al cambiar el departamento se limpia la ciudad (el select dependiente se recrea solo). */
    public function updatedFormDepartmentId(): void
    {
        $this->form->work_municipality_id = '';
    }

    public function save(ContractWorkflow $workflow): void
    {
        $contract = $this->contractId === null ? null : Contract::query()->findOrFail($this->contractId);
        $contract ? Gate::authorize('update', $contract) : Gate::authorize('create', Contract::class);

        try {
            $saved = $workflow->save($this->form->payload(), $contract);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(str_starts_with($field, 'form.') ? $field : "form.{$field}", $messages[0]);
            }

            return;
        } catch (QueryException $e) {
            Log::error('hr_contracts.save_failed', ['id' => $this->contractId, 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar el contrato. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('contract-saved', contractId: $saved->id);
        $this->toastSuccess($contract ? 'Contrato actualizado' : 'Contrato creado exitosamente');
        $this->closeModal();
    }

    /**
     * Empleados activos sin contrato activo (para crear desde Contratos), más el del contrato en edición:
     * "Pérez Gómez Ana · 1012345678".
     *
     * @return array<int, string>
     */
    #[Computed]
    public function employeeOptions(): array
    {
        $keep = $this->employeeFixed ? (int) $this->form->employee_id : null;

        return Employee::query()
            ->where(fn (Builder $query) => $query
                ->where('status', Status::Active)
                ->whereDoesntHave('contracts', fn (Builder $contracts) => $contracts->where('status', ContractStatus::Active))
                ->when($keep, fn (Builder $inner) => $inner->orWhere('id', $keep)))
            ->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'identification'])
            ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->last_name} {$employee->first_name} · {$employee->identification}"])
            ->all();
    }

    /**
     * Cargos activos, más el del contrato en edición.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function positionOptions(): array
    {
        $current = $this->form->position_id === '' ? null : (int) $this->form->position_id;

        return HrCharacteristicOption::query()
            ->whereHas('characteristic', fn (Builder $query) => $query->where('code', HrCharacteristic::POSITIONS_CODE))
            ->where(fn (Builder $query) => $query->where('status', Status::Active)->when($current, fn (Builder $inner) => $inner->orWhere('id', $current)))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    #[Computed]
    public function servicePointOptions(): array
    {
        return ServicePoint::query()->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (ServicePoint $point): array => [$point->id => "{$point->code} · {$point->name}"])->all();
    }

    /** @return array<int, string> */
    #[Computed]
    public function departmentOptions(): array
    {
        return GeographicLocation::childOptions(GeographicLevel::Department, GeographicLocation::colombiaId());
    }

    /** @return array<int, string> */
    #[Computed]
    public function cityOptions(): array
    {
        return GeographicLocation::childOptions(GeographicLevel::City, $this->form->department_id, $this->form->work_municipality_id);
    }

    /** @return array<string, string> */
    #[Computed]
    public function workScheduleOptions(): array
    {
        return HrCharacteristicOption::namesFor(Contract::WORK_SCHEDULE_CODE, $this->form->savedWorkSchedule);
    }

    public function render(): View
    {
        return view('humanresources::livewire.contracts.contract-form-modal');
    }
}
