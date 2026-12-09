<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasToggleableStatus;
use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use Carbon\CarbonImmutable;
use Database\Factories\ProviderLinkageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * Vinculación de un proveedor con un proceso (administrativo o comercial).
 *
 * Es la fila de los listados de proveedores de cada módulo: cada proceso la activa,
 * inactiva y negocia sus condiciones de pago sin afectar la vinculación del otro. La administrativa lleva
 * obligatoriamente su criterio de evaluación (FO-400-37, módulo Administrativo; EvaluationCriterion::ensureFor()) y la
 * comercial su segmento comercial (ensureSegmentFor()).
 *
 * @property int $id
 * @property int $provider_id
 * @property ProviderScope $scope
 * @property ProviderLinkageStatus $status
 * @property string|null $commercial_segment
 * @property string|null $payment_condition
 * @property string|null $payment_term
 * @property int|null $evaluation_criterion_id
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $form_required_at
 * @property string|null $form_required_reason
 * @property-read Provider $provider
 * @property-read EvaluationCriterion|null $evaluationCriterion
 */
final class ProviderLinkage extends Model implements HasToggleableStatus
{
    /** @use HasFactory<ProviderLinkageFactory> */
    use HasFactory;

    use SoftDeletes;
    use Userstamps;

    // Códigos de Characteristic de las condiciones que negocia cada proceso.
    public const COMMERCIAL_SEGMENT_CHARACTERISTIC_CODE = 'provider_commercial_segment';

    public const PAYMENT_CONDITION_CHARACTERISTIC_CODE = 'payment_condition';

    public const PAYMENT_TERM_CHARACTERISTIC_CODE = 'payment_term';

    protected $fillable = [
        'provider_id', 'scope', 'status', 'commercial_segment',
        'payment_condition', 'payment_term', 'evaluation_criterion_id', 'form_required_at', 'form_required_reason', 'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'scope' => ProviderScope::class,
            'status' => ProviderLinkageStatus::class,
            'approved_at' => 'datetime',
            'form_required_at' => 'datetime',
        ];
    }

    /**
     * Opciones del segmento comercial (característica provider_commercial_segment: Fabricante, Distribuidor,
     * Laboratorio), más la ya guardada aunque se haya inactivado.
     *
     * @return array<string, string>
     */
    public static function segmentOptions(?string $keep = null): array
    {
        $options = CharacteristicOption::forCharacteristicCode(self::COMMERCIAL_SEGMENT_CHARACTERISTIC_CODE)
            ->keys()->mapWithKeys(fn ($name) => [(string) $name => (string) $name])->all();

        return filled($keep) && ! isset($options[$keep]) ? [$keep => $keep] + $options : $options;
    }

    /**
     * Punto único del segmento comercial obligatorio (decisión del 2026-12-09): la vinculación comercial siempre lo
     * lleva y debe ser una opción de Características (o la ya guardada). En otro proceso no aplica (null).
     *
     * @throws ValidationException
     */
    public static function ensureSegmentFor(ProviderScope $scope, mixed $segment, ?string $keep = null): ?string
    {
        if ($scope !== ProviderScope::Commercial) {
            return null;
        }

        $segment = trim((string) $segment);

        if ($segment === '') {
            throw ValidationException::withMessages(['commercial_segment' => 'Seleccione el segmento comercial del proveedor.']);
        }

        if (! isset(self::segmentOptions($keep)[$segment])) {
            throw ValidationException::withMessages(['commercial_segment' => 'El segmento comercial no es válido.']);
        }

        return $segment;
    }

    /** @return BelongsTo<Provider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** @return BelongsTo<EvaluationCriterion, $this> */
    public function evaluationCriterion(): BelongsTo
    {
        return $this->belongsTo(EvaluationCriterion::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Ya fue aprobada alguna vez (Activa o Inactiva). */
    public function isApproved(): bool
    {
        return in_array($this->status, [ProviderLinkageStatus::Active, ProviderLinkageStatus::Inactive], true);
    }

    /** Solo se activa o inactiva una vinculación aprobada; las demás no cambian. */
    public function toggleStatus(): void
    {
        if (! $this->isApproved()) {
            return;
        }

        $this->status = $this->status === ProviderLinkageStatus::Active ? ProviderLinkageStatus::Inactive : ProviderLinkageStatus::Active;
        $this->save();
    }
}
