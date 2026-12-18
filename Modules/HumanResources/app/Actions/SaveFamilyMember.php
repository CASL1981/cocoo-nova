<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Actions;

use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Actions\Concerns\GuardsEmployeeResume;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\FamilyMember;

/**
 * Punto único de escritura del grupo familiar (hoja de vida). Reglas:
 * - Empleado activo (RN-04) y familiar del mismo empleado.
 * - Identificación y nombre únicos por empleado entre los no eliminados (RN-12), sin distinguir mayúsculas.
 * - La enfermedad (dato sensible) solo la cambia quien puede verla.
 */
final class SaveFamilyMember
{
    use GuardsEmployeeResume;

    /**
     * @param  array<string, mixed>  $data  atributos validados del formulario
     *
     * @throws ValidationException
     */
    public function execute(Employee $employee, array $data, ?FamilyMember $member = null, bool $canViewSensitive = false): FamilyMember
    {
        $this->ensureEditable($employee, $member);

        $data = $this->withoutSensitive($this->blanksToNull($data), ['illness'], $canViewSensitive);
        $data['name'] = mb_strtoupper((string) preg_replace('/\s+/u', ' ', (string) ($data['name'] ?? '')));

        if (isset($data['identification'])) {
            $data['identification'] = mb_strtoupper((string) preg_replace('/[\s.]+/u', '', (string) $data['identification']));
        }

        $member ??= new FamilyMember(['employee_id' => $employee->id]);
        $member->fill($data);

        if (($message = $member->duplicateMessage()) !== null) {
            throw ValidationException::withMessages([$member->duplicateField() ?? 'name' => $message]);
        }

        $member->save();

        return $member;
    }
}
