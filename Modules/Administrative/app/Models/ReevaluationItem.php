<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Administrative\App\Models\Concerns\HasScaleParameters;

/**
 * Criterio de una reevaluación: copia de ReevaluationCriterion al crearla y escala obtenida. Excepción a la regla 5
 * (sin SoftDeletes ni Userstamps): la auditoría la lleva la reevaluación.
 *
 * Tabla administrative_reevaluation_items.
 *
 * @property int $id
 * @property int $reevaluation_id
 * @property int|null $reevaluation_criterion_id Criterio original (referencia; los textos y el peso son la copia).
 * @property int $sort_order
 * @property string $name
 * @property string|null $description
 * @property int $weight Peso copiado del criterio (puntos sobre 100).
 * @property string $low_label
 * @property int $low_value
 * @property string $mid_label
 * @property int $mid_value
 * @property string $high_label
 * @property int $high_value
 * @property array<int|string, string>|null $intermediate_labels
 * @property int|null $scale Escala obtenida: entero entre low_value y high_value; null = sin calificar.
 */
final class ReevaluationItem extends Model
{
    use HasScaleParameters;

    /** Campos copiados del criterio al crear la reevaluación. */
    public const COPIED_FIELDS = ['sort_order', 'name', 'description', 'weight', 'low_label', 'low_value', 'mid_label', 'mid_value', 'high_label', 'high_value', 'intermediate_labels'];

    protected $table = 'administrative_reevaluation_items';

    protected $fillable = ['reevaluation_id', 'reevaluation_criterion_id', ...self::COPIED_FIELDS, 'scale'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'weight' => 'integer',
            'low_value' => 'integer',
            'mid_value' => 'integer',
            'high_value' => 'integer',
            'intermediate_labels' => 'array',
            'scale' => 'integer',
        ];
    }

    /**
     * Reevaluación a la que pertenece.
     *
     * @return BelongsTo<Reevaluation, $this>
     */
    public function reevaluation(): BelongsTo
    {
        return $this->belongsTo(Reevaluation::class);
    }

    /** Puntaje real (escala × peso); 0 sin calificar. Ej.: escala 4 y peso 25 → 100. */
    public function points(): int
    {
        return (int) $this->scale * $this->weight;
    }

    /** Puntaje máximo (peso × escala máxima = high_value). Ej.: peso 25 y escala alta 5 → 125. */
    public function maxPoints(): int
    {
        return $this->weight * $this->high_value;
    }
}
