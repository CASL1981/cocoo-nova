<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Enums\ContractStatus;
use Modules\HumanResources\App\Enums\ContractType;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Punto único de escritura de los contratos de trabajo (Talento Humano, fase 4): crear, editar, terminar y reabrir.
 *
 * Reglas:
 * - RN-05: un contrato nuevo solo para un empleado activo y sin otro contrato activo (bloqueo del empleado con
 *   lockForUpdate, así dos usuarios no crean dos contratos activos al tiempo).
 * - El contrato copia identificación y nombre del empleado al crearse y el nombre del cargo al guardarse: queda como
 *   se firmó aunque el empleado o el cargo cambien después.
 * - Término fijo: fecha de terminación obligatoria, posterior al ingreso y antes de cumplir un año (la plantilla es
 *   "a término fijo inferior a un año"), y período de prueba obligatorio. Los demás tipos no guardan terminación.
 * - Término fijo: las labores para las que se contrata (funciones del cargo, editables) salen en su PDF; los demás
 *   tipos no las guardan.
 * - Obra o labor: labor contratada obligatoria (sale en el PDF); los demás tipos no la guardan.
 * - Solo se edita un contrato activo; terminar pide fecha (≥ ingreso) y motivo; reabrir exige el empleado activo sin
 *   otro contrato activo.
 */
final class ContractWorkflow
{
    /**
     * Crea o edita un contrato.
     *
     * @param  array<string, mixed>  $data  atributos validados del formulario (employee_id solo al crear)
     *
     * @throws ValidationException
     */
    public function save(array $data, ?Contract $contract = null): Contract
    {
        return DB::transaction(function () use ($data, $contract): Contract {
            if ($contract !== null) {
                $contract = Contract::query()->lockForUpdate()->findOrFail($contract->id);

                if (! $contract->isActive()) {
                    throw ValidationException::withMessages(['contract' => 'El contrato está terminado: solo se consulta.']);
                }
            } else {
                $contract = new Contract(['status' => ContractStatus::Active]);
                $employee = $this->lockedEmployee((int) ($data['employee_id'] ?? 0));
                $contract->fill([
                    'employee_id' => $employee->id, 'identification' => $employee->identification, 'full_name' => $employee->fullName(),
                ]);
            }

            unset($data['employee_id']);
            $contract->fill($data);
            $contract->position_name = $this->positionName((int) $contract->position_id, $contract->exists ? $contract->getOriginal('position_id') : null);
            $this->applyTypeRules($contract);
            $contract->save();

            return $contract;
        });
    }

    /**
     * Termina el contrato con la fecha de retiro (igual o posterior al ingreso) y el motivo.
     *
     * @throws ValidationException
     */
    public function terminate(Contract $contract, string $retiredOn, string $reason): Contract
    {
        return DB::transaction(function () use ($contract, $retiredOn, $reason): Contract {
            $contract = Contract::query()->lockForUpdate()->findOrFail($contract->id);

            if (! $contract->isActive()) {
                throw ValidationException::withMessages(['retired_on' => 'El contrato ya está terminado.']);
            }

            $date = CarbonImmutable::parse($retiredOn)->startOfDay();

            if ($date->lt($contract->hiring_date)) {
                throw ValidationException::withMessages(['retired_on' => 'La fecha de retiro no puede ser anterior a la fecha de ingreso ('.$contract->hiring_date->format('d/m/Y').').']);
            }

            if (trim($reason) === '') {
                throw ValidationException::withMessages(['retirement_reason' => 'Escribe el motivo del retiro.']);
            }

            $contract->forceFill(['status' => ContractStatus::Terminated, 'retired_on' => $date, 'retirement_reason' => trim($reason)])->save();

            return $contract;
        });
    }

    /**
     * Reabre un contrato terminado (borra fecha y motivo de retiro) si el empleado está activo y no tiene otro activo.
     *
     * @throws ValidationException
     */
    public function reopen(Contract $contract): Contract
    {
        return DB::transaction(function () use ($contract): Contract {
            $contract = Contract::query()->lockForUpdate()->findOrFail($contract->id);

            if ($contract->isActive()) {
                throw ValidationException::withMessages(['contract' => 'El contrato ya está activo.']);
            }

            $this->lockedEmployee($contract->employee_id);
            $contract->forceFill(['status' => ContractStatus::Active, 'retired_on' => null, 'retirement_reason' => null])->save();

            return $contract;
        });
    }

    /** Empleado bloqueado para la transacción, activo y sin contrato activo (RN-05). */
    private function lockedEmployee(int $employeeId): Employee
    {
        $employee = Employee::query()->lockForUpdate()->find($employeeId);

        if ($employee === null) {
            throw ValidationException::withMessages(['employee_id' => 'Elige el empleado.']);
        }

        if (! $employee->isActive()) {
            throw ValidationException::withMessages(['employee_id' => 'El empleado no está activo.']);
        }

        if ($employee->hasActiveContract()) {
            throw ValidationException::withMessages(['employee_id' => 'El empleado ya tiene un contrato activo.']);
        }

        return $employee;
    }

    /** Nombre del cargo: una opción activa de Cargos, o la que ya tenía el contrato aunque ahora esté inactiva. */
    private function positionName(int $positionId, mixed $keepId): string
    {
        $name = HrCharacteristicOption::activePositionName($positionId, $keepId);

        if ($name === null) {
            throw ValidationException::withMessages(['position_id' => 'Elige un cargo activo de Talento Humano → Cargos.']);
        }

        return $name;
    }

    /** Datos que dependen del tipo de contrato (ver la descripción de la clase). */
    private function applyTypeRules(Contract $contract): void
    {
        if ($contract->contract_type === ContractType::FixedTerm) {
            if ($contract->end_date === null) {
                throw ValidationException::withMessages(['end_date' => 'El contrato a término fijo exige la fecha de terminación.']);
            }

            if ($contract->end_date->lte($contract->hiring_date) || $contract->end_date->gte($contract->hiring_date->addYear())) {
                throw ValidationException::withMessages(['end_date' => 'La terminación debe ser posterior al ingreso y antes de cumplir un año (término fijo inferior a un año).']);
            }

            if ($contract->probation_days === null) {
                throw ValidationException::withMessages(['probation_days' => 'El contrato a término fijo exige el período de prueba en días.']);
            }
        } else {
            $contract->end_date = null;
            $contract->functions = null;
        }

        if ($contract->contract_type === ContractType::WorkLabor) {
            if (blank($contract->job)) {
                throw ValidationException::withMessages(['job' => 'El contrato por obra o labor exige la labor contratada.']);
            }
        } else {
            $contract->job = null;
        }
    }
}
