<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Forms;

use App\Livewire\Concerns\SanitizesPayload;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\HumanResources\App\Enums\EvaluationLevelColor;
use Modules\HumanResources\App\Models\EvaluationLevel;

/**
 * Formulario de un nivel de evaluación: nombre, rango (dos decimales, ambos extremos incluidos) y color.
 */
final class EvaluationLevelForm extends Form
{
    use SanitizesPayload;

    public string $name = '';

    public string $min_result = '';

    public string $max_result = '';

    public string $color = 'primary';

    public function setLevel(EvaluationLevel $level): void
    {
        $this->name = $level->name;
        $this->min_result = $level->min_result;
        $this->max_result = $level->max_result;
        $this->color = $level->color->value;
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'min_result' => ['required', 'numeric', 'decimal:0,2', 'between:1,5'],
            'max_result' => ['required', 'numeric', 'decimal:0,2', 'between:1,5', 'gte:min_result'],
            'color' => ['required', Rule::enum(EvaluationLevelColor::class)],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return ['min_result.decimal' => 'Usa máximo dos decimales (ej. 3.50).', 'max_result.decimal' => 'Usa máximo dos decimales (ej. 3.99).',
            'max_result.gte' => 'El máximo no puede ser menor que el mínimo.'];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['name' => 'nombre', 'min_result' => 'mínimo', 'max_result' => 'máximo', 'color' => 'color'];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return $this->sanitize($this->validate());
    }
}
