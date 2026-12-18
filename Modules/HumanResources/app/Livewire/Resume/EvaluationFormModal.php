<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Resume;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Computed;
use Modules\HumanResources\App\Actions\SaveEvaluation;
use Modules\HumanResources\App\Livewire\Forms\EvaluationForm;
use Modules\HumanResources\App\Models\Evaluation;
use Modules\HumanResources\App\Models\EvaluationLevel;

/**
 * Modal de una evaluación de desempeño (hoja de vida). Muestra la interpretación calculada mientras se escribe el
 * resultado; guarda con SaveEvaluation.
 */
final class EvaluationFormModal extends EmployeeResumeFormModal
{
    public EvaluationForm $form;

    protected function lineClass(): string
    {
        return Evaluation::class;
    }

    protected function eventPrefix(): string
    {
        return 'evaluation';
    }

    protected function label(): string
    {
        return 'Evaluación';
    }

    protected function fillForm(Model $line): void
    {
        if ($line instanceof Evaluation) {
            $this->form->setEvaluation($line);
        }
    }

    protected function persist(?Model $line): Model
    {
        return app(SaveEvaluation::class)->execute($this->employee, $this->form->payload(), $line instanceof Evaluation ? $line : null);
    }

    protected function resetForm(): void
    {
        $this->form->reset();
    }

    /** Nivel que interpreta el resultado escrito (solo informativo; null si no es un resultado válido o cae en un hueco). */
    #[Computed]
    public function level(): ?EvaluationLevel
    {
        $value = str_replace(',', '.', trim($this->form->result));

        return is_numeric($value) && (float) $value >= 1 && (float) $value <= 5 ? EvaluationLevel::forResult($value) : null;
    }

    /** Niveles activos para la ayuda del campo: "Crítica 1.00 – 2.99 · Aceptable 3.00 – 4.00 · …". */
    #[Computed]
    public function levelsHint(): string
    {
        return EvaluationLevel::query()->where('status', 'active')->orderBy('min_result')->get()
            ->map(fn (EvaluationLevel $level): string => $level->name.' '.$level->rangeLabel())->implode(' · ');
    }

    public function render(): View
    {
        return view('humanresources::livewire.resume.evaluation-form-modal');
    }
}
