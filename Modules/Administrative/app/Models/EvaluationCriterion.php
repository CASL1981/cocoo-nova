<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Contracts\HasToggleableStatus;
use App\Enums\ProviderScope;
use App\Enums\Status;
use App\Models\CharacteristicOption;
use App\Models\ProviderLinkage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\ValidationException;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\App\Enums\ProviderImpact;
use Modules\Administrative\App\Enums\SupplyType;
use Modules\Administrative\Database\Factories\EvaluationCriterionFactory;

/**
 * Criterio de evaluación de proveedores (formato FO-400-37 v4): un bien o servicio con su impacto (Alto, Medio,
 * Bajo → 2, 1, 0) y el seguimiento y control que se le hace (opción de la característica provider_follow_up_method).
 *
 * Cada vinculación administrativa de un proveedor tiene obligatoriamente un criterio
 * (`provider_linkages.evaluation_criterion_id`); el criterio en uso no se elimina, solo se inactiva.
 *
 * Tabla administrative_evaluation_criteria. Escritura con SaveEvaluationCriterion.
 *
 * @property int $id
 * @property SupplyType $supply_type Bien o Servicio.
 * @property string $description Bien o servicio evaluado; único sin distinguir mayúsculas, incluidos eliminados.
 * @property ProviderImpact $impact Alto, Medio o Bajo; Alto obliga a la reevaluación anual (FO-400-38).
 * @property string $follow_up Texto de la opción de provider_follow_up_method (no es llave foránea).
 * @property Status $status
 */
final class EvaluationCriterion extends Model implements HasToggleableStatus
{
    /** @use HasFactory<EvaluationCriterionFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Característica con los textos de "Seguimiento y control" del formato. */
    public const FOLLOW_UP_CHARACTERISTIC_CODE = 'provider_follow_up_method';

    protected $table = 'administrative_evaluation_criteria';

    protected $fillable = ['supply_type', 'description', 'impact', 'follow_up', 'status'];

    protected function casts(): array
    {
        return [
            'supply_type' => SupplyType::class,
            'impact' => ProviderImpact::class,
            'status' => Status::class,
        ];
    }

    protected static function newFactory(): EvaluationCriterionFactory
    {
        return EvaluationCriterionFactory::new();
    }

    /**
     * Vinculaciones de proveedor (administrativas) que usan este criterio.
     *
     * @return HasMany<ProviderLinkage, $this>
     */
    public function linkages(): HasMany
    {
        return $this->hasMany(ProviderLinkage::class, 'evaluation_criterion_id');
    }

    /** Asignado a alguna vinculación administrativa (aunque esté eliminada): no se elimina. */
    public function isInUse(): bool
    {
        return ProviderLinkage::withTrashed()->where('evaluation_criterion_id', $this->id)->exists();
    }

    /** Alterna Activo ↔ Inactivo y guarda. Un criterio inactivo deja de ofrecerse, pero lo conserva quien ya lo tiene. */
    public function toggleStatus(): void
    {
        $this->status = $this->status === Status::Active ? Status::Inactive : Status::Active;
        $this->save();
    }

    /** Texto para selects y listados: "Fumigación (Servicio · impacto Alto)". */
    public function label(): string
    {
        return "{$this->description} ({$this->supply_type->label()} · impacto {$this->impact->label()})";
    }

    /** El proceso del proveedor exige criterio de evaluación (hoy solo Administrativo). */
    public static function requiredFor(ProviderScope $scope): bool
    {
        return $scope === ProviderScope::Administrative;
    }

    /**
     * Criterios elegibles para un proveedor: activos y no eliminados, más el ya guardado ($keepId) aunque esté
     * inactivo (si está eliminado no aparece: la consulta excluye eliminados). Ordenados por descripción.
     *
     * @return array<int, string> id => etiqueta
     */
    public static function options(?int $keepId = null): array
    {
        return self::query()
            ->where(fn (Builder $query) => $query->where('status', Status::Active)
                ->when($keepId, fn (Builder $inner) => $inner->orWhere('id', $keepId)))
            ->orderBy('description')
            ->get()
            ->mapWithKeys(fn (self $criterion) => [$criterion->id => $criterion->label()])
            ->all();
    }

    /**
     * Punto único de la regla "todo proveedor administrativo tiene un criterio": valida el criterio elegido para una
     * vinculación del proceso y devuelve su id (null en los procesos que no lo usan). Acepta el que ya tenía ($keepId)
     * aunque se haya inactivado. $field es el campo del formulario donde se muestra el error.
     *
     * @throws ValidationException
     */
    public static function ensureFor(ProviderScope $scope, mixed $criterionId, ?int $keepId = null, string $field = 'evaluation_criterion_id'): ?int
    {
        if (! self::requiredFor($scope)) {
            return null;
        }

        $id = is_numeric($criterionId) ? (int) $criterionId : null;

        if ($id === null || ! array_key_exists($id, self::options($keepId))) {
            throw ValidationException::withMessages([$field => 'Elige el criterio de evaluación del proveedor (FO-400-37).']);
        }

        return $id;
    }

    /** Regla de validación del criterio de un proveedor (mismas opciones del select). */
    public static function selectableRule(?int $keepId = null): In
    {
        return Rule::in(array_keys(self::options($keepId)));
    }

    /**
     * Textos de seguimiento activos de la característica, más el ya guardado ($keep) aunque se haya inactivado,
     * ordenados alfabéticamente (texto => texto).
     *
     * @return array<string, string>
     */
    public static function followUpOptions(?string $keep = null): array
    {
        $options = CharacteristicOption::forCharacteristicCode(self::FOLLOW_UP_CHARACTERISTIC_CODE)->all();

        if ($keep !== null && $keep !== '' && ! isset($options[$keep])) {
            $options[$keep] = $keep;
        }

        ksort($options);

        return $options;
    }
}
