<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Forms;

use App\Livewire\Concerns\SanitizesPayload;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\HumanResources\App\Enums\ArlRiskLevel;
use Modules\HumanResources\App\Enums\ContractType;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\ContractNovelty;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Formulario de la seguridad social y novedad de un contrato. Valida formato y opciones; la vigencia (dentro del
 * contrato, sin cruces) y el cargo los valida SaveContractNovelty. EPS, pensiones, cesantías, ARL y jornada son
 * opciones de Características de Talento Humano (se guarda el texto; la ya guardada se conserva aunque cambie la
 * lista). El salario solo se pide a quien ve datos sensibles: sin ese permiso, al editar se conserva el guardado.
 */
final class ContractNoveltyForm extends Form
{
    use SanitizesPayload;

    public string $starts_on = '';

    public string $ends_on = '';

    public string $position_id = '';

    public string $service_point_id = '';

    public string $contract_type = '';

    public ?string $salary = null;

    public string $work_schedule = '';

    public string $eps = '';

    public string $pension_fund = '';

    public string $severance_fund = '';

    public string $arl = '';

    public string $arl_risk_level = '';

    public string $observations = '';

    /**
     * Textos ya guardados de las listas (se conservan como opción aunque la característica cambie).
     *
     * @var array<string, string|null>
     */
    public array $saved = [];

    /** Se pide el salario (quien ve datos sensibles); si no, el payload no lo incluye. */
    public bool $withSalary = true;

    /**
     * Campo => código de la característica de la que salen sus opciones.
     *
     * @return array<string, string>
     */
    public static function listCodes(): array
    {
        return [
            'work_schedule' => Contract::WORK_SCHEDULE_CODE,
            'eps' => ContractNovelty::EPS_CODE,
            'pension_fund' => ContractNovelty::PENSION_FUND_CODE,
            'severance_fund' => ContractNovelty::SEVERANCE_FUND_CODE,
            'arl' => ContractNovelty::ARL_CODE,
        ];
    }

    /**
     * Al agregar: propone las condiciones y afiliaciones de la última novedad del contrato o, si es la primera, las
     * del contrato con inicio en su fecha de ingreso.
     */
    public function proposeFrom(Contract $contract, ?ContractNovelty $last): void
    {
        if ($last !== null) {
            $this->fillFrom($last);
            $this->starts_on = '';
            $this->ends_on = '';
            $this->observations = '';

            return;
        }

        $this->starts_on = $contract->hiring_date->format('Y-m-d');
        $this->position_id = (string) $contract->position_id;
        $this->service_point_id = (string) $contract->service_point_id;
        $this->contract_type = $contract->contract_type->value;
        $this->salary = (string) $contract->salary;
        $this->work_schedule = (string) $contract->work_schedule;
        $this->saved['work_schedule'] = $contract->work_schedule;
    }

    public function setNovelty(ContractNovelty $novelty): void
    {
        $this->fillFrom($novelty);
    }

    private function fillFrom(ContractNovelty $novelty): void
    {
        $this->starts_on = $novelty->starts_on->format('Y-m-d');
        $this->ends_on = (string) $novelty->ends_on?->format('Y-m-d');
        $this->position_id = (string) $novelty->position_id;
        $this->service_point_id = (string) $novelty->service_point_id;
        $this->contract_type = $novelty->contract_type->value;
        $this->salary = (string) $novelty->salary;
        $this->arl_risk_level = $novelty->arl_risk_level->value;
        $this->observations = (string) $novelty->observations;

        foreach (array_keys(self::listCodes()) as $field) {
            $value = $novelty->getAttribute($field);
            $this->{$field} = (string) $value;
            $this->saved[$field] = is_string($value) ? $value : null;
        }
    }

    /**
     * Opciones [texto => texto] de un campo de lista, con la ya guardada.
     *
     * @return array<string, string>
     */
    public function optionsFor(string $field): array
    {
        return HrCharacteristicOption::namesFor(self::listCodes()[$field], $this->saved[$field] ?? null);
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        $list = fn (string $field, bool $required): array => [$required ? 'required' : 'nullable', Rule::in(array_keys($this->optionsFor($field)))];

        return [
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'position_id' => ['required', 'integer'],
            'service_point_id' => ['required', 'integer', Rule::exists('service_points', 'id')->whereNull('deleted_at')],
            'contract_type' => ['required', Rule::enum(ContractType::class)],
            'salary' => $this->withSalary ? ['required', 'numeric', 'min:1', 'max:999999999999'] : ['nullable'],
            'work_schedule' => $list('work_schedule', false),
            'eps' => $list('eps', true),
            'pension_fund' => $list('pension_fund', true),
            'severance_fund' => $list('severance_fund', false),
            'arl' => $list('arl', true),
            'arl_risk_level' => ['required', Rule::enum(ArlRiskLevel::class)],
            'observations' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'starts_on' => 'fecha de inicio', 'ends_on' => 'fecha de fin', 'position_id' => 'cargo', 'service_point_id' => 'sede',
            'contract_type' => 'tipo de contrato', 'salary' => 'salario', 'work_schedule' => 'jornada', 'eps' => 'EPS',
            'pension_fund' => 'fondo de pensiones', 'severance_fund' => 'fondo de cesantías', 'arl' => 'ARL',
            'arl_risk_level' => 'clase de riesgo', 'observations' => 'observaciones',
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());

        // Salario en pesos enteros; sin permiso de datos sensibles no se envía (se conserva el guardado).
        if ($this->withSalary) {
            $data['salary'] = (int) round((float) $data['salary']);
        } else {
            unset($data['salary']);
        }

        return $data;
    }
}
