<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Models\Process;
use App\Models\ServicePoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Enums\RequisitionType;
use Modules\Administrative\Database\Factories\RequisitionFactory;

/**
 * Requisición de un empleado para un período y una categoría (Mis requisiciones).
 *
 * Reglas (decisiones del 2026-11-18):
 * - Una ordinaria por empleado, período y categoría; la extraordinaria la habilita Administrativa.
 * - Se edita en Borrador: la ordinaria hasta el corte (o si Administrativa la devolvió después del corte,
 *   `reopened_at`); la extraordinaria mientras el período no esté cerrado.
 * - La ordinaria en borrador al pasar el corte queda "No enviada" (RequisitionWorkflow::markUnsubmitted).
 * - Enviada, la revisa el director del proceso revisor (`review_process_id`) hasta `review_deadline_on`;
 *   vencido el plazo, Administrativa da prórrogas o la aprueba tal como se pidió (RequisitionReview).
 * - Aprobada, entra a la gestión del período y la categoría (RequisitionManagement) y se entrega
 *   (RequisitionDeliveries); el empleado confirma el recibido de cada entrega.
 *
 * @property int $id
 * @property int $period_id
 * @property int $user_id
 * @property string $category
 * @property int|null $process_id
 * @property int|null $service_point_id
 * @property RequisitionType $type
 * @property string|null $justification
 * @property RequisitionStatus $status
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $reopened_at
 * @property int|null $review_process_id
 * @property CarbonImmutable|null $review_deadline_on
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $review_comment
 * @property bool $approved_on_expiry
 * @property CarbonImmutable|null $expiry_notified_at
 * @property-read Process|null $reviewProcess
 * @property-read User|null $reviewer
 * @property-read Period|null $period
 * @property-read User|null $user
 * @property-read Process|null $process
 * @property-read ServicePoint|null $servicePoint
 */
final class Requisition extends Model
{
    /** @use HasFactory<RequisitionFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    protected $table = 'administrative_requisitions';

    protected $fillable = [
        'period_id', 'user_id', 'category', 'process_id', 'service_point_id', 'type', 'justification', 'status',
        'submitted_at', 'reopened_at', 'review_process_id', 'review_deadline_on', 'reviewed_by', 'reviewed_at',
        'review_comment', 'approved_on_expiry', 'expiry_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => RequisitionType::class,
            'status' => RequisitionStatus::class,
            'submitted_at' => 'immutable_datetime',
            'reopened_at' => 'immutable_datetime',
            'review_deadline_on' => 'immutable_date',
            'reviewed_at' => 'immutable_datetime',
            'approved_on_expiry' => 'boolean',
            'expiry_notified_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): RequisitionFactory
    {
        return RequisitionFactory::new();
    }

    /** @return BelongsTo<Period, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return BelongsTo<Process, $this> */
    public function process(): BelongsTo
    {
        return $this->belongsTo(Process::class)->withTrashed();
    }

    /** @return BelongsTo<ServicePoint, $this> */
    public function servicePoint(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class)->withTrashed();
    }

    /** @return BelongsTo<Process, $this> */
    public function reviewProcess(): BelongsTo
    {
        return $this->belongsTo(Process::class, 'review_process_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    /** @return HasMany<ReviewExtension, $this> */
    public function extensions(): HasMany
    {
        return $this->hasMany(ReviewExtension::class);
    }

    /** @return HasMany<RequisitionItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(RequisitionItem::class);
    }

    /** @return HasMany<RequisitionLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(RequisitionLog::class);
    }

    /** @return HasMany<Delivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    /** Número visible (ej. REQ-00012). */
    public function number(): string
    {
        return 'REQ-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** Enviada y dentro del plazo de revisión: el director todavía puede revisarla. */
    public function awaitsReview(): bool
    {
        return $this->status === RequisitionStatus::Submitted && ! $this->reviewExpired();
    }

    /** Enviada y con el plazo de revisión (incluidas las prórrogas) vencido. */
    public function reviewExpired(): bool
    {
        return $this->status === RequisitionStatus::Submitted
            && $this->review_deadline_on !== null
            && CarbonImmutable::today()->greaterThan($this->review_deadline_on);
    }

    /**
     * Requisiciones enviadas con el plazo de revisión vencido.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeReviewExpired(Builder $query): Builder
    {
        return $query->where('status', RequisitionStatus::Submitted)->whereDate('review_deadline_on', '<', CarbonImmutable::today()->toDateString());
    }

    /**
     * Requisiciones enviadas que el director todavía puede revisar.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAwaitingReview(Builder $query): Builder
    {
        return $query->where('status', RequisitionStatus::Submitted)
            ->where(fn (Builder $q) => $q->whereNull('review_deadline_on')->orWhereDate('review_deadline_on', '>=', CarbonImmutable::today()->toDateString()));
    }

    /**
     * Se pueden cambiar sus líneas y enviarla: en borrador, con el período no cerrado y, si es ordinaria,
     * antes del corte o devuelta a borrador después del corte. Requiere la relación period cargada.
     */
    public function isEditable(): bool
    {
        $period = $this->period;

        if ($this->status !== RequisitionStatus::Draft || $period === null || $period->isClosed()) {
            return false;
        }

        return $this->type === RequisitionType::Extraordinary || $this->reopened_at !== null || ! $period->cutoffPassed();
    }
}
