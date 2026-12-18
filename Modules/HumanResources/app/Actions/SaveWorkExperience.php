<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Actions;

use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Actions\Concerns\GuardsEmployeeResume;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\WorkExperience;

/**
 * Punto único de escritura de la experiencia laboral (hoja de vida): empleado activo (RN-04), retiro ≥ inicio e
 * inicio no futuro; el salario (dato sensible) solo lo cambia quien puede verlo.
 */
final class SaveWorkExperience
{
    use GuardsEmployeeResume;

    /**
     * @param  array<string, mixed>  $data  atributos validados del formulario
     *
     * @throws ValidationException
     */
    public function execute(Employee $employee, array $data, ?WorkExperience $experience = null, bool $canViewSensitive = false): WorkExperience
    {
        $this->ensureEditable($employee, $experience);

        $data = $this->withoutSensitive($this->blanksToNull($data), ['salary'], $canViewSensitive);

        $experience ??= new WorkExperience(['employee_id' => $employee->id]);
        $experience->fill($data);

        if ($experience->start_date->isFuture()) {
            throw ValidationException::withMessages(['start_date' => 'La fecha de inicio no puede ser futura.']);
        }

        if ($experience->end_date !== null && $experience->end_date->lt($experience->start_date)) {
            throw ValidationException::withMessages(['end_date' => 'La fecha de retiro no puede ser anterior a la de inicio.']);
        }

        $experience->save();

        return $experience;
    }
}
