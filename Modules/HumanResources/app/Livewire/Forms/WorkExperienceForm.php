<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Forms;

use App\Enums\GeographicLevel;
use App\Livewire\Concerns\SanitizesPayload;
use App\Models\GeographicLocation;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\HumanResources\App\Enums\CompanyNature;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use Modules\HumanResources\App\Models\WorkExperience;

/**
 * Formulario de una experiencia laboral (hoja de vida). Retiro vacío = trabajo actual; el salario se captura en pesos.
 * La ciudad se elige por departamento → ciudad de Colombia (el departamento solo alimenta el select y no se guarda) y
 * el tipo de contrato es una opción de la característica hr_contract_type (se guarda el texto).
 */
final class WorkExperienceForm extends Form
{
    use SanitizesPayload;

    public string $company = '';

    public string $nature = 'private';

    public string $position = '';

    public string $immediate_supervisor = '';

    public string $start_date = '';

    public string $end_date = '';

    public string $department_id = '';

    public string $municipality_id = '';

    public string $phone = '';

    public string $contract_type = '';

    /** Tipo de contrato ya guardado: se conserva como opción aunque la característica cambie. */
    public ?string $savedContractType = null;

    public ?string $salary = null;

    public string $main_duties = '';

    public string $reason_for_leaving = '';

    public function setExperience(WorkExperience $experience): void
    {
        $this->company = $experience->company;
        $this->nature = $experience->nature->value;
        $this->position = $experience->position;
        $this->immediate_supervisor = (string) $experience->immediate_supervisor;
        $this->start_date = $experience->start_date->format('Y-m-d');
        $this->end_date = (string) $experience->end_date?->format('Y-m-d');
        $this->municipality_id = (string) ($experience->municipality_id ?? '');
        $this->department_id = (string) ($experience->municipality_id === null ? '' : GeographicLocation::query()->whereKey($experience->municipality_id)->value('parent_id'));
        $this->phone = (string) $experience->phone;
        $this->contract_type = (string) $experience->contract_type;
        $this->savedContractType = $experience->contract_type;
        $this->salary = $experience->salary === null ? null : (string) $experience->salary;
        $this->main_duties = (string) $experience->main_duties;
        $this->reason_for_leaving = (string) $experience->reason_for_leaving;
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        return [
            'company' => ['required', 'string', 'max:200'],
            'nature' => ['required', Rule::enum(CompanyNature::class)],
            'position' => ['required', 'string', 'max:150'],
            'immediate_supervisor' => ['nullable', 'string', 'max:150'],
            'start_date' => ['required', 'date', 'before_or_equal:today'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'department_id' => ['nullable', GeographicLocation::existsRule(GeographicLevel::Department)],
            'municipality_id' => ['required_with:department_id', 'nullable',
                GeographicLocation::existsRule(GeographicLevel::City, $this->department_id, withParent: true)],
            'phone' => ['nullable', 'string', 'max:20'],
            'contract_type' => ['nullable', Rule::in(array_keys(HrCharacteristicOption::namesFor(WorkExperience::CONTRACT_TYPE_CODE, $this->savedContractType)))],
            'salary' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'main_duties' => ['nullable', 'string', 'max:2000'],
            'reason_for_leaving' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['company' => 'empresa', 'nature' => 'naturaleza', 'position' => 'cargo', 'immediate_supervisor' => 'jefe inmediato',
            'start_date' => 'fecha de inicio', 'end_date' => 'fecha de retiro', 'department_id' => 'departamento', 'municipality_id' => 'ciudad', 'phone' => 'teléfono',
            'contract_type' => 'tipo de contrato', 'salary' => 'salario', 'main_duties' => 'funciones', 'reason_for_leaving' => 'motivo de retiro'];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());
        unset($data['department_id']);

        // El salario se guarda en pesos enteros (el campo de moneda admite decimales).
        if (isset($data['salary'])) {
            $data['salary'] = (int) round((float) $data['salary']);
        }

        return $data;
    }
}
