<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Contracts\HasToggleableStatus;
use App\Enums\Status;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\App\Models\Concerns\HasScaleParameters;
use Modules\Administrative\Database\Factories\ReevaluationCriterionFactory;

/**
 * Criterio de desempeño de la reevaluación de proveedores (FO-400-38 v4): peso sobre 100 y tres parámetros con su
 * escala (1, 4 y 5 en el formato). Editable (decisión del 2026-12-04); cada reevaluación copia los criterios activos al
 * crearse, así un cambio no altera las reevaluaciones ya hechas. Los criterios activos deben sumar 100.
 *
 * Tabla administrative_reevaluation_criteria. Los parámetros de la escala se documentan en HasScaleParameters.
 *
 * @property int $id
 * @property int $sort_order Orden en que aparece en el formato.
 * @property string $name
 * @property string|null $description Qué evalúa el criterio.
 * @property int $weight Peso en puntos sobre 100 (ej. 25 = 25 %).
 * @property string $low_label
 * @property int $low_value
 * @property string $mid_label
 * @property int $mid_value
 * @property string $high_label
 * @property int $high_value
 * @property array<int|string, string>|null $intermediate_labels
 * @property Status $status
 */
final class ReevaluationCriterion extends Model implements HasToggleableStatus
{
    /** @use HasFactory<ReevaluationCriterionFactory> */
    use HasFactory, HasScaleParameters, SoftDeletes, Userstamps;

    /** Suma obligatoria de los pesos de los criterios activos (pesos en puntos porcentuales). */
    public const TOTAL_WEIGHT = 100;

    protected $table = 'administrative_reevaluation_criteria';

    protected $fillable = [
        'sort_order', 'name', 'description', 'weight', 'low_label', 'low_value', 'mid_label', 'mid_value', 'high_label', 'high_value', 'intermediate_labels', 'status',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'weight' => 'integer',
            'low_value' => 'integer',
            'mid_value' => 'integer',
            'high_value' => 'integer',
            'intermediate_labels' => 'array',
            'status' => Status::class,
        ];
    }

    protected static function newFactory(): ReevaluationCriterionFactory
    {
        return ReevaluationCriterionFactory::new();
    }

    /**
     * Copias del criterio en las reevaluaciones (si tiene alguna, el criterio está en uso y no se elimina).
     *
     * @return HasMany<ReevaluationItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ReevaluationItem::class);
    }

    /**
     * Alterna Activo ↔ Inactivo y guarda. No valida la suma de pesos: ReevaluationWorkflow::create no crea
     * reevaluaciones mientras los activos no sumen TOTAL_WEIGHT.
     */
    public function toggleStatus(): void
    {
        $this->status = $this->status === Status::Active ? Status::Inactive : Status::Active;
        $this->save();
    }

    /** Suma de los pesos de los criterios activos (no eliminados); debe ser TOTAL_WEIGHT (100) para reevaluar. */
    public static function activeWeight(): int
    {
        return (int) self::query()->where('status', Status::Active)->sum('weight');
    }
}
