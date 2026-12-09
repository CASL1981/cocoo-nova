<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Enums\ProviderScope;
use App\Livewire\Concerns\SanitizesPayload;
use App\Models\CharacteristicOption;
use App\Models\ProviderLinkage;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * Condiciones que negocia cada proceso con el proveedor: segmento (solo comercial, obligatorio), condición y plazo de pago, y el
 * criterio de evaluación FO-400-37 (solo administrativo, obligatorio).
 */
final class ProviderLinkageTermsForm extends Form
{
    use SanitizesPayload;

    public ?string $commercial_segment = null;

    public ?string $payment_condition = null;

    public ?string $payment_term = null;

    public int|string|null $evaluation_criterion_id = null;

    // El segmento comercial solo aplica a la vinculación comercial.
    public bool $commercial = false;

    // El criterio de evaluación solo aplica (y es obligatorio) en la vinculación administrativa.
    public bool $requiresCriterion = false;

    // Criterio guardado: se acepta aunque se haya inactivado.
    public ?int $savedCriterionId = null;

    // Segmento guardado: se acepta aunque su opción se haya inactivado.
    public ?string $savedSegment = null;

    public function setLinkage(ProviderLinkage $linkage): void
    {
        $this->commercial = $linkage->scope === ProviderScope::Commercial;
        $this->requiresCriterion = EvaluationCriterion::requiredFor($linkage->scope);
        $this->savedCriterionId = $linkage->evaluation_criterion_id;
        $this->savedSegment = $linkage->commercial_segment;
        $this->fill($linkage->only(['commercial_segment', 'payment_condition', 'payment_term', 'evaluation_criterion_id']));
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        return [
            // Obligatorio en la vinculación comercial (2026-12-09); no aplica en las demás.
            'commercial_segment' => $this->commercial
                ? ['required', Rule::in(array_keys(ProviderLinkage::segmentOptions($this->savedSegment)))]
                : ['nullable', Rule::in([])],
            'payment_condition' => ['nullable', Rule::in($this->options(ProviderLinkage::PAYMENT_CONDITION_CHARACTERISTIC_CODE))],
            'payment_term' => ['nullable', Rule::in($this->options(ProviderLinkage::PAYMENT_TERM_CHARACTERISTIC_CODE))],
            'evaluation_criterion_id' => $this->requiresCriterion
                ? ['required', 'integer', EvaluationCriterion::selectableRule($this->savedCriterionId)]
                : ['nullable'],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['commercial_segment' => 'segmento comercial', 'payment_condition' => 'condición de pago', 'payment_term' => 'plazo de pago',
            'evaluation_criterion_id' => 'criterio de evaluación'];
    }

    /** @return array<string, string|int|null> */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());

        return [
            'commercial_segment' => $data['commercial_segment'] ?? null,
            'payment_condition' => $data['payment_condition'] ?? null,
            'payment_term' => $data['payment_term'] ?? null,
            ...($this->requiresCriterion ? ['evaluation_criterion_id' => (int) $data['evaluation_criterion_id']] : []),
        ];
    }

    /** @return list<string> */
    private function options(string $code): array
    {
        return array_values(CharacteristicOption::forCharacteristicCode($code)->keys()->map(fn ($name) => (string) $name)->values()->all());
    }
}
