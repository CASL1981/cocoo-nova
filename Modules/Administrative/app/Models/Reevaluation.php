<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Models\ProviderLinkage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\App\Enums\ProviderImpact;
use Modules\Administrative\App\Enums\ReevaluationResult;
use Modules\Administrative\App\Enums\ReevaluationStatus;
use Modules\Administrative\App\Enums\SupplyType;
use Modules\Administrative\Database\Factories\ReevaluationFactory;

/**
 * Reevaluación de un proveedor (formato FO-400-38 v4, decisiones del 2026-12-04): solo proveedores administrativos
 * activos cuyo criterio de evaluación (FO-400-37) tiene impacto Alto; una por proveedor y año. Calificación =
 * Σ(escala × peso) / Σ(peso × escala máxima) × 100 y resultado ReevaluationResult, que solo informa.
 *
 * Tabla administrative_reevaluations (única por provider_linkage_id + year). Escritura con ReevaluationWorkflow.
 *
 * @property int $id
 * @property int $provider_linkage_id Vinculación administrativa reevaluada.
 * @property int $year Año de la reevaluación (el de evaluated_on).
 * @property CarbonImmutable $evaluated_on Fecha de la reevaluación.
 * @property SupplyType $supply_type Copiado del criterio FO-400-37 de la vinculación.
 * @property string $supply_description Bien o servicio, copiado del criterio FO-400-37.
 * @property string|null $score Calificación sobre 100 con 2 decimales; null hasta finalizar.
 * @property ReevaluationResult|null $result Resultado según la calificación; null hasta finalizar.
 * @property string|null $conditions Campo "Criterios condicionados" del formato (texto libre).
 * @property string|null $observations
 * @property ReevaluationStatus $status
 * @property CarbonImmutable|null $finalized_at
 * @property int|null $finalized_by Usuario que finalizó.
 * @property-read ProviderLinkage $linkage
 * @property-read Collection<int, ReevaluationItem> $items
 * @property-read Collection<int, ReevaluationDocument> $documents
 * @property-read User|null $finalizer
 */
final class Reevaluation extends Model
{
    /** @use HasFactory<ReevaluationFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /**
     * Datos del formato físico vigente (doc/evalución proveedores/FO-400-38 07-2026 OASIS - Reevaluacion.xls) para el
     * encabezado del PDF. Fijos en código: una versión nueva del formato se actualiza aquí.
     */
    public const FORM = ['code' => 'FO-400-38', 'version' => '4', 'issued_on' => '27/05/2019', 'title' => 'REEVALUACIÓN DE PROVEEDORES DE BIENES / SERVICIOS'];

    protected $table = 'administrative_reevaluations';

    protected $fillable = [
        'provider_linkage_id', 'year', 'evaluated_on', 'supply_type', 'supply_description', 'score', 'result',
        'conditions', 'observations', 'status', 'finalized_at', 'finalized_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'evaluated_on' => 'date',
            'supply_type' => SupplyType::class,
            'score' => 'decimal:2',
            'result' => ReevaluationResult::class,
            'status' => ReevaluationStatus::class,
            'finalized_at' => 'datetime',
        ];
    }

    protected static function newFactory(): ReevaluationFactory
    {
        return ReevaluationFactory::new();
    }

    /**
     * Vinculación del proveedor reevaluada (incluye eliminadas).
     *
     * @return BelongsTo<ProviderLinkage, $this>
     */
    public function linkage(): BelongsTo
    {
        return $this->belongsTo(ProviderLinkage::class, 'provider_linkage_id')->withTrashed();
    }

    /**
     * Criterios copiados con su escala, en el orden del formato (sort_order y luego id).
     *
     * @return HasMany<ReevaluationItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ReevaluationItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Soportes adjuntos, en el orden en que se cargaron.
     *
     * @return HasMany<ReevaluationDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ReevaluationDocument::class)->orderBy('id');
    }

    /**
     * Usuario que finalizó la reevaluación.
     *
     * @return BelongsTo<User, $this>
     */
    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    /** En Borrador: se puede calificar, editar el encabezado y cargar o quitar soportes. */
    public function isDraft(): bool
    {
        return $this->status === ReevaluationStatus::Draft;
    }

    /**
     * Vinculaciones que se reevalúan: administrativas, activas y con criterio FO-400-37 de impacto Alto.
     *
     * @param  Builder<ProviderLinkage>  $query
     * @return Builder<ProviderLinkage>
     */
    public static function eligibleLinkages(Builder $query): Builder
    {
        return $query->where('provider_linkages.scope', ProviderScope::Administrative)
            ->where('provider_linkages.status', ProviderLinkageStatus::Active)
            ->whereHas('evaluationCriterion', fn (Builder $criterion) => $criterion->where('impact', ProviderImpact::High));
    }

    /**
     * Proveedores por reevaluar en el año: elegibles y sin reevaluación (no eliminada) de ese año, ordenados por
     * nombre del proveedor.
     *
     * - `$includeDrafts = false` (por defecto): una reevaluación en Borrador ya cuenta; es la lista del modal de
     *   crear (un proveedor con Borrador no admite otra reevaluación del año).
     * - `$includeDrafts = true`: el proveedor sigue pendiente hasta FINALIZAR (decisión del 2026-12-09); es el aviso
     *   de pendientes del listado. Cada vinculación trae `draft_reevaluation_id` (id del Borrador, o null).
     *
     * @return Collection<int, ProviderLinkage>
     */
    public static function pendingLinkages(int $year, bool $includeDrafts = false): Collection
    {
        $reevaluations = fn ($query) => $query->from('administrative_reevaluations as r')
            ->whereColumn('r.provider_linkage_id', 'provider_linkages.id')->where('r.year', $year)->whereNull('r.deleted_at');

        return self::eligibleLinkages(ProviderLinkage::query())
            ->whereNotExists(fn ($query) => $reevaluations($query->selectRaw('1'))
                ->when($includeDrafts, fn ($query) => $query->where('r.status', ReevaluationStatus::Finalized->value)))
            ->join('providers', 'providers.id', '=', 'provider_linkages.provider_id')
            ->orderBy('providers.name')
            ->select('provider_linkages.*')
            ->when($includeDrafts, fn (Builder $query) => $query->selectSub(
                fn ($sub) => $reevaluations($sub->select('r.id'))->where('r.status', ReevaluationStatus::Draft->value)->limit(1),
                'draft_reevaluation_id',
            ))
            ->with(['provider:id,name,identification', 'evaluationCriterion'])
            ->get();
    }

    /**
     * Calificación sobre 100 y resultado de unas líneas; null si falta calificar alguna o si no hay líneas (o todas
     * pesan 0).
     *
     * Calificación = Σ(escala × peso) / Σ(peso × escala máxima) × 100, redondeada a 2 decimales.
     * Ej.: criterio A peso 60, escala 4 de 5; criterio B peso 40, escala 3 de 5 →
     * (4×60 + 3×40) / (60×5 + 40×5) × 100 = 360 / 500 × 100 = 72 → Aprobado.
     *
     * @param  iterable<ReevaluationItem>  $items
     * @return array{score: float, result: ReevaluationResult}|null
     */
    public static function grade(iterable $items): ?array
    {
        $points = 0;
        $max = 0;

        foreach ($items as $item) {
            if ($item->scale === null) {
                return null;
            }

            $points += $item->points();
            $max += $item->maxPoints();
        }

        if ($max === 0) {
            return null;
        }

        $score = round($points / $max * 100, 2);

        return ['score' => $score, 'result' => ReevaluationResult::for($score)];
    }

    /**
     * Calificación para mostrar con formato colombiano: sin decimales si es entera ("73"), si no con 2 decimales
     * y coma ("72,50"). null si aún no tiene calificación.
     */
    public function scoreLabel(): ?string
    {
        if ($this->score === null) {
            return null;
        }

        $value = (float) $this->score;

        return number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2, ',', '.');
    }
}
