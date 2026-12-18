<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Actions;

use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Actions\Concerns\GuardsEmployeeResume;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\Evaluation;
use Modules\HumanResources\App\Models\EvaluationLevel;

/**
 * Punto único de escritura de las evaluaciones de desempeño: empleado activo (RN-04), fin del período ≥ inicio,
 * fecha de evaluación no futura, resultado de 1.00 a 5.00 con hasta dos decimales e interpretación tomada del nivel
 * de evaluación activo que cubre el resultado (EvaluationLevel::forResult). Se copian su nombre y color: cambiar
 * los niveles después no altera la evaluación (al editarla sí se reinterpreta con los niveles vigentes).
 */
final class SaveEvaluation
{
    use GuardsEmployeeResume;

    /**
     * @param  array<string, mixed>  $data  atributos validados del formulario
     *
     * @throws ValidationException
     */
    public function execute(Employee $employee, array $data, ?Evaluation $evaluation = null): Evaluation
    {
        $this->ensureEditable($employee, $evaluation);

        $data = $this->blanksToNull($data);
        $cents = EvaluationLevel::cents($data['result'] ?? 0);

        if ($cents < EvaluationLevel::MIN_CENTS || $cents > EvaluationLevel::MAX_CENTS) {
            throw ValidationException::withMessages(['result' => 'El resultado debe estar entre 1.00 y 5.00.']);
        }

        $result = number_format($cents / 100, 2, '.', '');
        $level = EvaluationLevel::forResult($result);

        if ($level === null) {
            throw ValidationException::withMessages(['result' => "Ningún nivel de evaluación activo cubre el resultado {$result}: revísalo en Talento Humano → Niveles de evaluación."]);
        }

        $evaluation ??= new Evaluation(['employee_id' => $employee->id]);
        $evaluation->fill([...$data, 'result' => $result, 'interpretation' => $level->name, 'interpretation_color' => $level->color]);

        if ($evaluation->period_end->lt($evaluation->period_start)) {
            throw ValidationException::withMessages(['period_end' => 'El fin del período no puede ser anterior al inicio.']);
        }

        if ($evaluation->evaluated_on->isFuture()) {
            throw ValidationException::withMessages(['evaluated_on' => 'La fecha de evaluación no puede ser futura.']);
        }

        $evaluation->save();

        return $evaluation;
    }
}
