<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Actions;

use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Actions\Concerns\GuardsEmployeeResume;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Datos demográficos del empleado (hoja de vida, SARLAFT): PEP, administra recursos públicos y grupos de población
 * especial. Son datos sensibles: la pantalla exige employees-update + employees-process. Empleado activo (RN-04).
 * Los grupos son opciones activas de hr_population_group (más las ya guardadas, aunque se hayan inactivado).
 */
final class SaveEmployeeDemographics
{
    use GuardsEmployeeResume;

    /**
     * @param  array{is_pep: bool, manages_public_resources: bool, population_groups: list<string>}  $data
     *
     * @throws ValidationException
     */
    public function execute(Employee $employee, array $data): Employee
    {
        $this->ensureEditable($employee, null);

        $allowed = array_keys(HrCharacteristicOption::namesFor(Employee::POPULATION_GROUP_CODE));
        $groups = array_values(array_unique($data['population_groups']));
        $invalid = array_diff($groups, $allowed, $employee->population_groups ?? []);

        if ($invalid !== []) {
            throw ValidationException::withMessages(['population_groups' => 'Elige grupos de la lista de Talento Humano → Características.']);
        }

        $employee->forceFill([
            'is_pep' => $data['is_pep'],
            'manages_public_resources' => $data['manages_public_resources'],
            'population_groups' => $groups === [] ? null : $groups,
        ])->save();

        return $employee;
    }
}
