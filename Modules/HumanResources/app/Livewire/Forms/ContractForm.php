<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Forms;

use App\Enums\GeographicLevel;
use App\Livewire\Concerns\SanitizesPayload;
use App\Models\GeographicLocation;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\HumanResources\App\Enums\ContractType;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Formulario del contrato de trabajo. Valida formato y existencia; las reglas del negocio (empleado activo sin otro
 * contrato, cargo activo, datos según el tipo) las aplica ContractWorkflow. La ciudad se elige por departamento →
 * ciudad de Colombia (el departamento no se guarda); la jornada es una opción de hr_work_schedule (se guarda el texto).
 * El salario solo se pide a quien ve datos sensibles: sin ese permiso, al editar se conserva el guardado.
 */
final class ContractForm extends Form
{
    use SanitizesPayload;

    public string $employee_id = '';

    public string $contract_type = 'indefinite';

    public string $hiring_date = '';

    public string $end_date = '';

    public string $position_id = '';

    public string $service_point_id = '';

    public string $department_id = '';

    public string $work_municipality_id = '';

    public string $probation_days = '';

    public ?string $salary = null;

    public string $work_schedule = '';

    /** Jornada ya guardada: se conserva como opción aunque la característica cambie. */
    public ?string $savedWorkSchedule = null;

    public string $job = '';

    /** Labores para las que se contrata (término fijo): se proponen desde las funciones del cargo. */
    public string $functions = '';

    public string $observations = '';

    /** Se pide el salario (quien ve datos sensibles); si no, el payload no lo incluye. */
    public bool $withSalary = true;

    /** Al crear: propone el cargo, la sede y la ciudad de residencia del empleado elegido. */
    public function proposeFrom(Employee $employee): void
    {
        $this->employee_id = (string) $employee->id;
        $this->position_id = (string) $employee->position_id;
        $this->service_point_id = (string) $employee->service_point_id;
        $this->functions = self::positionFunctions($employee->position_id);

        if ($employee->residence_municipality_id !== null) {
            $this->setMunicipality($employee->residence_municipality_id);
        }
    }

    public function setContract(Contract $contract): void
    {
        $this->employee_id = (string) $contract->employee_id;
        $this->contract_type = $contract->contract_type->value;
        $this->hiring_date = $contract->hiring_date->format('Y-m-d');
        $this->end_date = (string) $contract->end_date?->format('Y-m-d');
        $this->position_id = (string) $contract->position_id;
        $this->service_point_id = (string) $contract->service_point_id;
        $this->setMunicipality($contract->work_municipality_id);
        $this->probation_days = (string) ($contract->probation_days ?? '');
        $this->salary = (string) $contract->salary;
        $this->work_schedule = (string) $contract->work_schedule;
        $this->savedWorkSchedule = $contract->work_schedule;
        $this->job = (string) $contract->job;
        $this->functions = (string) $contract->functions;
        $this->observations = (string) $contract->observations;
    }

    /** Funciones guardadas en el cargo (Talento Humano → Cargos), o vacío. */
    public static function positionFunctions(?int $positionId): string
    {
        return $positionId === null ? '' : (string) HrCharacteristicOption::query()->whereKey($positionId)->value('functions');
    }

    private function setMunicipality(int $municipalityId): void
    {
        $this->work_municipality_id = (string) $municipalityId;
        $this->department_id = (string) GeographicLocation::query()->whereKey($municipalityId)->value('parent_id');
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer'],
            'contract_type' => ['required', Rule::enum(ContractType::class)],
            'hiring_date' => ['required', 'date'],
            'end_date' => [Rule::requiredIf($this->contract_type === ContractType::FixedTerm->value), 'nullable', 'date', 'after:hiring_date'],
            'position_id' => ['required', 'integer'],
            'service_point_id' => ['required', 'integer', Rule::exists('service_points', 'id')->whereNull('deleted_at')],
            'department_id' => ['required', GeographicLocation::existsRule(GeographicLevel::Department)],
            'work_municipality_id' => ['required', GeographicLocation::existsRule(GeographicLevel::City, $this->department_id, withParent: true)],
            'probation_days' => [Rule::requiredIf($this->contract_type === ContractType::FixedTerm->value), 'nullable', 'integer', 'between:1,60'],
            'salary' => $this->withSalary ? ['required', 'numeric', 'min:1', 'max:999999999999'] : ['nullable'],
            'work_schedule' => ['nullable', Rule::in(array_keys(HrCharacteristicOption::namesFor(Contract::WORK_SCHEDULE_CODE, $this->savedWorkSchedule)))],
            'job' => [Rule::requiredIf($this->contract_type === ContractType::WorkLabor->value), 'nullable', 'string', 'max:200'],
            'functions' => ['nullable', 'string', 'max:5000'],
            'observations' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'end_date.required' => 'El contrato a término fijo exige la fecha de terminación.',
            'probation_days.required' => 'El contrato a término fijo exige el período de prueba.',
            'probation_days.between' => 'El período de prueba va de 1 a 60 días (máximo dos meses).',
            'job.required' => 'El contrato por obra o labor exige la labor contratada.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'employee_id' => 'empleado', 'contract_type' => 'tipo de contrato', 'hiring_date' => 'fecha de ingreso',
            'end_date' => 'fecha de terminación', 'position_id' => 'cargo', 'service_point_id' => 'sede', 'department_id' => 'departamento',
            'work_municipality_id' => 'ciudad', 'probation_days' => 'período de prueba', 'salary' => 'salario', 'work_schedule' => 'jornada',
            'job' => 'labor contratada', 'functions' => 'labores para las cuales ha sido contratado', 'observations' => 'observaciones',
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());
        unset($data['department_id']);

        // Salario en pesos enteros; sin permiso de datos sensibles no se envía (se conserva el guardado).
        if ($this->withSalary) {
            $data['salary'] = (int) round((float) $data['salary']);
        } else {
            unset($data['salary']);
        }

        $data['probation_days'] = ($data['probation_days'] ?? null) === null ? null : (int) $data['probation_days'];

        return $data;
    }
}
