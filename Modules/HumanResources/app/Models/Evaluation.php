<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\HumanResources\App\Enums\EvaluationLevelColor;
use Modules\HumanResources\App\Enums\EvaluationType;
use Modules\HumanResources\Database\Factories\EvaluationFactory;

/**
 * Evaluación de desempeño de un empleado (hoja de vida, fase 3). El resultado va de 1.00 a 5.00 con hasta dos
 * decimales; SaveEvaluation copia el nombre y el color del nivel de evaluación que lo cubre (no se editan).
 *
 * @property int $id
 * @property int $employee_id
 * @property EvaluationType $type
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property CarbonImmutable $evaluated_on
 * @property string $result
 * @property string $interpretation
 * @property EvaluationLevelColor $interpretation_color
 */
final class Evaluation extends Model
{
    /** @use HasFactory<EvaluationFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    protected $table = 'hr_evaluations';

    protected $fillable = ['employee_id', 'type', 'period_start', 'period_end', 'evaluated_on', 'result', 'interpretation', 'interpretation_color'];

    protected static function newFactory(): EvaluationFactory
    {
        return EvaluationFactory::new();
    }

    protected function casts(): array
    {
        return [
            'type' => EvaluationType::class, 'interpretation_color' => EvaluationLevelColor::class, 'result' => 'decimal:2',
            'period_start' => 'date', 'period_end' => 'date', 'evaluated_on' => 'date',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Período evaluado: "01/01/2026 – 31/12/2026". */
    public function periodLabel(): string
    {
        return $this->period_start->format('d/m/Y').' – '.$this->period_end->format('d/m/Y');
    }
}
