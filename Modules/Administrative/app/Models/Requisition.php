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
 * - Las requisiciones iniciales del sistema anterior quedan Cerradas con `legacy_order_id` (ImportRequisitionHistory):
 *   son el historial de consumo de las alertas y solo se consultan.
 *
 * Tabla administrative_requisitions. El número visible REQ-00001 se deriva del id (number()), no se guarda.
 *
 * @property int $id
 * @property int $period_id
 * @property int $user_id Empleado solicitante.
 * @property string $category Texto de la categoría de artículos (supply_article_category).
 * @property int|null $process_id Proceso del empleado copiado al crear (snapshot).
 * @property int|null $service_point_id Sede (C.U.) del empleado copiada al crear (snapshot).
 * @property RequisitionType $type
 * @property string|null $justification Obligatoria en las extraordinarias.
 * @property RequisitionStatus $status
 * @property CarbonImmutable|null $submitted_at Fecha y hora del último envío.
 * @property CarbonImmutable|null $reopened_at Cuándo Administrativa la devolvió a Borrador después del corte; con valor, la ordinaria se puede editar aunque haya pasado el corte.
 * @property int|null $review_process_id Proceso cuyo director la revisa, fijado al enviar (el del empleado, o Gerencia si el empleado es el director).
 * @property CarbonImmutable|null $review_deadline_on Último día para revisarla: el mayor entre el plazo del período y los días hábiles desde el envío; lo amplían las prórrogas.
 * @property int|null $reviewed_by Director (o reemplazo) que la revisó.
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $review_comment Comentario de la revisión: motivo del rechazo (obligatorio) o del ajuste (opcional).
 * @property bool $approved_on_expiry true = la aprobó Administrativa al vencer el plazo de revisión.
 * @property CarbonImmutable|null $expiry_notified_at Cuándo se avisó el vencimiento del plazo (un aviso por plazo; la prórroga lo limpia).
 * @property int|null $legacy_order_id Id del pedido en el sistema anterior (solo requisiciones Cerradas importadas; único).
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
        'review_comment', 'approved_on_expiry', 'expiry_notified_at', 'legacy_order_id',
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

    /**
     * Período de la requisición (incluye eliminados).
     *
     * @return BelongsTo<Period, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class)->withTrashed();
    }

    /**
     * Empleado solicitante.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * Proceso del empleado al crear la requisición.
     *
     * @return BelongsTo<Process, $this>
     */
    public function process(): BelongsTo
    {
        return $this->belongsTo(Process::class)->withTrashed();
    }

    /**
     * Sede (C.U.) del empleado al crear la requisición.
     *
     * @return BelongsTo<ServicePoint, $this>
     */
    public function servicePoint(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class)->withTrashed();
    }

    /**
     * Proceso cuyo director (o reemplazo) revisa la requisición.
     *
     * @return BelongsTo<Process, $this>
     */
    public function reviewProcess(): BelongsTo
    {
        return $this->belongsTo(Process::class, 'review_process_id')->withTrashed();
    }

    /**
     * Usuario que la revisó.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    /**
     * Prórrogas otorgadas solo a esta requisición (las de todo un proceso revisor no aparecen aquí).
     *
     * @return HasMany<ReviewExtension, $this>
     */
    public function extensions(): HasMany
    {
        return $this->hasMany(ReviewExtension::class);
    }

    /**
     * Líneas (artículos) de la requisición.
     *
     * @return HasMany<RequisitionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(RequisitionItem::class);
    }

    /**
     * Historial de acciones.
     *
     * @return HasMany<RequisitionLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(RequisitionLog::class);
    }

    /**
     * Entregas registradas al empleado.
     *
     * @return HasMany<Delivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    /** Número visible: "REQ-" + id con ceros a la izquierda hasta 5 dígitos (ej. id 12 → REQ-00012). */
    public function number(): string
    {
        return 'REQ-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** Enviada y dentro del plazo de revisión: el director todavía puede revisarla. */
    public function awaitsReview(): bool
    {
        return $this->status === RequisitionStatus::Submitted && ! $this->reviewExpired();
    }

    /**
     * Enviada y con el plazo de revisión (incluidas las prórrogas) vencido: hoy es posterior a review_deadline_on
     * (el último día del plazo todavía se puede revisar). Sin plazo (null) nunca vence.
     */
    public function reviewExpired(): bool
    {
        return $this->status === RequisitionStatus::Submitted
            && $this->review_deadline_on !== null
            && CarbonImmutable::today()->greaterThan($this->review_deadline_on);
    }

    /**
     * Requisiciones enviadas con el plazo de revisión vencido (misma regla que reviewExpired(), en SQL).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeReviewExpired(Builder $query): Builder
    {
        return $query->where('status', RequisitionStatus::Submitted)->whereDate('review_deadline_on', '<', CarbonImmutable::today()->toDateString());
    }

    /**
     * Requisiciones enviadas que el director todavía puede revisar: sin plazo o con plazo hoy o después
     * (misma regla que awaitsReview(), en SQL).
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
