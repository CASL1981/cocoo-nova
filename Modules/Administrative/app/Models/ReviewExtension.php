<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Models\CharacteristicOption;
use App\Models\Process;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\Database\Factories\ReviewExtensionFactory;

/**
 * Prórroga del plazo de revisión que otorga Administrativa (decisión del 2026-10-23, ilimitadas): para todas
 * las requisiciones pendientes de un director (proceso revisor) en el período, o para una requisición.
 *
 * Es el soporte documental: la nueva fecha límite se copia a `review_deadline_on` de cada requisición cubierta
 * (RequisitionReview::extend). La novedad sale de la característica `review_extension_reason`.
 *
 * @property int $id
 * @property int $period_id
 * @property int $review_process_id
 * @property int|null $requisition_id
 * @property string $reason
 * @property string $observations
 * @property CarbonImmutable $ends_on
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property-read Period|null $period
 * @property-read Process|null $reviewProcess
 * @property-read Requisition|null $requisition
 * @property-read User|null $creator
 */
final class ReviewExtension extends Model
{
    /** @use HasFactory<ReviewExtensionFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Característica con las novedades de las prórrogas (incapacidad, permiso, reuniones…). */
    public const REASON_CHARACTERISTIC_CODE = 'review_extension_reason';

    protected $table = 'administrative_review_extensions';

    protected $fillable = ['period_id', 'review_process_id', 'requisition_id', 'reason', 'observations', 'ends_on'];

    protected function casts(): array
    {
        return ['ends_on' => 'immutable_date'];
    }

    protected static function newFactory(): ReviewExtensionFactory
    {
        return ReviewExtensionFactory::new();
    }

    /** @return BelongsTo<Period, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class)->withTrashed();
    }

    /** @return BelongsTo<Process, $this> */
    public function reviewProcess(): BelongsTo
    {
        return $this->belongsTo(Process::class, 'review_process_id')->withTrashed();
    }

    /** @return BelongsTo<Requisition, $this> */
    public function requisition(): BelongsTo
    {
        return $this->belongsTo(Requisition::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * Novedades activas para los selects (texto => texto), más la ya guardada.
     *
     * @return array<string, string>
     */
    public static function reasonOptions(?string $keep = null): array
    {
        $options = CharacteristicOption::forCharacteristicCode(self::REASON_CHARACTERISTIC_CODE)->all();

        if ($keep !== null && $keep !== '' && ! isset($options[$keep])) {
            $options[$keep] = $keep;
        }

        return $options;
    }
}
