<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Resume;

use App\Livewire\Concerns\Notifies;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\HumanResources\App\Actions\SaveEmployeeDemographics;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Hoja de vida → Datos demográficos (SARLAFT y población especial): PEP, administra recursos públicos y grupos de
 * población especial. Dato sensible: se ve con employees-process (viewSensitive) y se cambia con employees-update,
 * con el empleado activo. Un solo registro por empleado (columnas del empleado), se guarda con "Actualizar".
 *
 * @property-read Employee $employee
 */
final class EmployeeDemographicsPanel extends Component
{
    use Notifies;

    #[Locked]
    public int $employeeId;

    public bool $isPep = false;

    public bool $managesPublicResources = false;

    /** @var list<string> */
    public array $populationGroups = [];

    public function mount(int $employeeId): void
    {
        $this->employeeId = $employeeId;
        Gate::authorize('viewSensitive', Employee::class);

        $employee = $this->employee;
        $this->isPep = $employee->is_pep;
        $this->managesPublicResources = $employee->manages_public_resources;
        $this->populationGroups = $employee->population_groups ?? [];
    }

    #[Computed]
    public function employee(): Employee
    {
        return Employee::query()->findOrFail($this->employeeId);
    }

    #[Computed]
    public function editable(): bool
    {
        return $this->employee->isActive() && Gate::allows('update', $this->employee);
    }

    /**
     * Grupos de la lista (activos) más los ya marcados aunque se hayan inactivado.
     *
     * @return list<string>
     */
    #[Computed]
    public function groupOptions(): array
    {
        $names = array_keys(HrCharacteristicOption::namesFor(Employee::POPULATION_GROUP_CODE));

        return array_values(array_unique([...$names, ...($this->employee->population_groups ?? [])]));
    }

    public function save(SaveEmployeeDemographics $action): void
    {
        Gate::authorize('viewSensitive', Employee::class);
        Gate::authorize('update', $this->employee);

        try {
            $action->execute($this->employee, [
                'is_pep' => $this->isPep,
                'manages_public_resources' => $this->managesPublicResources,
                'population_groups' => array_values(array_filter($this->populationGroups, 'is_string')),
            ]);
        } catch (ValidationException $e) {
            $this->toastError((string) collect($e->errors())->flatten()->first());

            return;
        }

        unset($this->employee);
        $this->toastSuccess('Datos demográficos actualizados');
    }

    public function render(): View
    {
        return view('humanresources::livewire.resume.employee-demographics-panel');
    }
}
