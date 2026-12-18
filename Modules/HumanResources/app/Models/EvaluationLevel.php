<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Models;

use App\Contracts\HasToggleableStatus;
use App\Enums\Status;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\HumanResources\App\Enums\EvaluationLevelColor;
use Modules\HumanResources\Database\Factories\EvaluationLevelFactory;

/**
 * Nivel de interpretación de las evaluaciones de desempeño (Talento Humano → Niveles de evaluación). Los usuarios
 * definen los niveles libremente: nombre, rango de resultados con dos decimales (incluidos ambos extremos) y color.
 * Los activos no se cruzan (SaveEvaluationLevel y EvaluationLevelPolicy); los huecos se informan con
 * coverageGaps() pero no bloquean: una evaluación cuyo resultado no cae en ningún nivel no se puede guardar.
 *
 * @property int $id
 * @property string $name
 * @property string $min_result
 * @property string $max_result
 * @property EvaluationLevelColor $color
 * @property Status $status
 */
final class EvaluationLevel extends Model implements HasToggleableStatus
{
    /** @use HasFactory<EvaluationLevelFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Escala de las evaluaciones en centésimas: 1.00 a 5.00. */
    public const MIN_CENTS = 100;

    public const MAX_CENTS = 500;

    protected $table = 'hr_evaluation_levels';

    protected $fillable = ['name', 'min_result', 'max_result', 'color', 'status'];

    protected static function newFactory(): EvaluationLevelFactory
    {
        return EvaluationLevelFactory::new();
    }

    protected function casts(): array
    {
        return ['min_result' => 'decimal:2', 'max_result' => 'decimal:2', 'color' => EvaluationLevelColor::class, 'status' => Status::class];
    }

    /** Resultado en centésimas enteras (evita comparar decimales flotantes). Ej.: cents('4.12') = 412. */
    public static function cents(float|string|null $value): int
    {
        return (int) round((float) $value * 100);
    }

    /** Nivel activo que cubre el resultado, o null si cae en un hueco. Ej.: forResult(4.12) = Satisfactorio. */
    public static function forResult(float|string $result): ?self
    {
        $cents = self::cents($result);

        return self::query()->where('status', Status::Active)->orderBy('min_result')->get()
            ->first(fn (self $level): bool => self::cents($level->min_result) <= $cents && $cents <= self::cents($level->max_result));
    }

    /**
     * Rangos de 1.00 a 5.00 que ningún nivel activo cubre. Ej.: ['3.00 – 3.49'].
     *
     * @return list<string>
     */
    public static function coverageGaps(): array
    {
        $gaps = [];
        $next = self::MIN_CENTS;

        foreach (self::query()->where('status', Status::Active)->orderBy('min_result')->get() as $level) {
            $min = self::cents($level->min_result);

            if ($min > $next) {
                $gaps[] = self::format($next).' – '.self::format($min - 1);
            }

            $next = max($next, self::cents($level->max_result) + 1);
        }

        if ($next <= self::MAX_CENTS) {
            $gaps[] = self::format($next).' – '.self::format(self::MAX_CENTS);
        }

        return $gaps;
    }

    /** Otro nivel activo (no eliminado) cuyo rango se cruza con el de este; null si no hay cruce. */
    public function overlappingLevel(): ?self
    {
        $min = self::cents($this->min_result);
        $max = self::cents($this->max_result);

        return self::query()->where('status', Status::Active)->when($this->exists, fn ($query) => $query->whereKeyNot($this->id))->get()
            ->first(fn (self $level): bool => self::cents($level->min_result) <= $max && $min <= self::cents($level->max_result));
    }

    public function overlaps(): bool
    {
        return $this->overlappingLevel() !== null;
    }

    /** Rango legible: "3.00 – 4.00". */
    public function rangeLabel(): string
    {
        return self::format(self::cents($this->min_result)).' – '.self::format(self::cents($this->max_result));
    }

    public function toggleStatus(): void
    {
        $this->status = $this->status === Status::Active ? Status::Inactive : Status::Active;
        $this->save();
    }

    private static function format(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
