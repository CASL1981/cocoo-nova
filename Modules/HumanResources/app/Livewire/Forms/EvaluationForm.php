<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Forms;

use App\Livewire\Concerns\SanitizesPayload;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\HumanResources\App\Enums\EvaluationType;
use Modules\HumanResources\App\Models\Evaluation;

/**
 * Formulario de una evaluación de desempeño. La interpretación no se captura: SaveEvaluation la toma del nivel de
 * evaluación que cubre el resultado.
 */
final class EvaluationForm extends Form
{
    use SanitizesPayload;

    public string $type = 'annual';

    public string $period_start = '';

    public string $period_end = '';

    public string $evaluated_on = '';

    public string $result = '';

    public function setEvaluation(Evaluation $evaluation): void
    {
        $this->type = $evaluation->type->value;
        $this->period_start = $evaluation->period_start->format('Y-m-d');
        $this->period_end = $evaluation->period_end->format('Y-m-d');
        $this->evaluated_on = $evaluation->evaluated_on->format('Y-m-d');
        $this->result = $evaluation->result;
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(EvaluationType::class)],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'evaluated_on' => ['required', 'date', 'before_or_equal:today'],
            'result' => ['required', 'numeric', 'decimal:0,2', 'between:1,5'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return ['result.decimal' => 'El resultado admite máximo dos decimales (ej. 4.12).'];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['type' => 'tipo', 'period_start' => 'inicio del período', 'period_end' => 'fin del período',
            'evaluated_on' => 'fecha de evaluación', 'result' => 'resultado'];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return $this->sanitize($this->validate());
    }
}
