<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Actions;

use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Actions\Concerns\GuardsEmployeeResume;
use Modules\HumanResources\App\Models\AcademicRecord;
use Modules\HumanResources\App\Models\Employee;

/**
 * Punto único de escritura de la información académica (hoja de vida): empleado activo (RN-04) y, si se graduó,
 * fecha de grado obligatoria y no futura.
 */
final class SaveAcademicRecord
{
    use GuardsEmployeeResume;

    /**
     * @param  array<string, mixed>  $data  atributos validados del formulario
     *
     * @throws ValidationException
     */
    public function execute(Employee $employee, array $data, ?AcademicRecord $record = null): AcademicRecord
    {
        $this->ensureEditable($employee, $record);

        $record ??= new AcademicRecord(['employee_id' => $employee->id]);
        $record->fill($this->blanksToNull($data));

        if ($record->graduated && $record->completion_date === null) {
            throw ValidationException::withMessages(['completion_date' => 'Indica la fecha de grado.']);
        }

        if ($record->graduated && $record->completion_date->isFuture()) {
            throw ValidationException::withMessages(['completion_date' => 'La fecha de grado no puede ser futura.']);
        }

        $record->save();

        return $record;
    }
}
