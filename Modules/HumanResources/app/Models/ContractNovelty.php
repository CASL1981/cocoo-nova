<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Models;

use App\Models\ServicePoint;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\HumanResources\App\Enums\ArlRiskLevel;
use Modules\HumanResources\App\Enums\ContractType;
use Modules\HumanResources\Database\Factories\ContractNoveltyFactory;

/**
 * Seguridad social y novedad de un contrato (Talento Humano, fase 5; doc/especificacion-talento-humano.md §3.5).
 *
 * Una vigencia (starts_on → ends_on, vacío = vigente) con cargo, sede, tipo de contrato, salario, jornada y las
 * afiliaciones (EPS, pensiones, cesantías, ARL y clase de riesgo). Las vigencias de un contrato no se cruzan: una
 * novedad nueva no cierra la anterior, el sistema avisa y pide corregirla (decisión del 2026-12-18). No cambia el
 * contrato firmado ni el empleado. Escritura en SaveContractNovelty. El salario es un dato sensible.
 *
 * @property int $id
 * @property int $contract_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property int $position_id
 * @property string $position_name
 * @property int $service_point_id
 * @property ContractType $contract_type
 * @property int $salary
 * @property string|null $work_schedule
 * @property string $eps
 * @property string $pension_fund
 * @property string|null $severance_fund
 * @property string $arl
 * @property ArlRiskLevel $arl_risk_level
 * @property string|null $observations
 */
final class ContractNovelty extends Model
{
    /** @use HasFactory<ContractNoveltyFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Características de Talento Humano con las entidades (se guarda el texto de la opción). */
    public const EPS_CODE = 'hr_eps';

    public const PENSION_FUND_CODE = 'hr_pension_fund';

    public const SEVERANCE_FUND_CODE = 'hr_severance_fund';

    public const ARL_CODE = 'hr_arl';

    protected $table = 'hr_contract_novelties';

    protected $fillable = [
        'contract_id', 'starts_on', 'ends_on', 'position_id', 'position_name', 'service_point_id', 'contract_type', 'salary',
        'work_schedule', 'eps', 'pension_fund', 'severance_fund', 'arl', 'arl_risk_level', 'observations',
    ];

    protected static function newFactory(): ContractNoveltyFactory
    {
        return ContractNoveltyFactory::new();
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'contract_type' => ContractType::class,
            'arl_risk_level' => ArlRiskLevel::class,
            'salary' => 'integer',
        ];
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** @return BelongsTo<ServicePoint, $this> */
    public function servicePoint(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class)->withTrashed();
    }

    /** Vigente hoy: empezó y no ha terminado. */
    public function isCurrent(): bool
    {
        $today = CarbonImmutable::today();

        return $this->starts_on->lte($today) && ($this->ends_on === null || $this->ends_on->gte($today));
    }

    /** "01/02/2026 – 31/07/2026" o "Desde 01/02/2026" si no tiene fin. */
    public function periodLabel(): string
    {
        return $this->ends_on === null
            ? 'Desde '.$this->starts_on->format('d/m/Y')
            : $this->starts_on->format('d/m/Y').' – '.$this->ends_on->format('d/m/Y');
    }

    /**
     * Primera novedad del contrato que se cruza con la vigencia [inicio, fin] (fin null = sin fin), sin contar las
     * eliminadas ni la novedad $exceptId. Ej.: con una del 01/02/2026 sin fin, otra desde el 01/06/2026 se cruza.
     */
    public static function overlapping(int $contractId, CarbonImmutable $startsOn, ?CarbonImmutable $endsOn, ?int $exceptId = null): ?self
    {
        return self::query()
            ->where('contract_id', $contractId)
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $startsOn->toDateString()))
            ->when($endsOn !== null, fn (Builder $query) => $query->whereDate('starts_on', '<=', $endsOn->toDateString()))
            ->orderBy('starts_on')
            ->first();
    }

    /**
     * Mensaje cuando la vigencia se cruza con $other: la novedad anterior no se cierra sola, se pide corregirla.
     * Ej.: "Ya hay una novedad vigente desde 01/02/2026 sin fecha de fin: corrígela con su fecha de fin antes de
     * registrar esta."
     */
    public static function overlapMessage(self $other): string
    {
        return $other->ends_on === null
            ? 'Ya hay una novedad vigente desde '.$other->starts_on->format('d/m/Y').' sin fecha de fin: corrígela con su fecha de fin antes de registrar esta.'
            : 'Se cruza con la novedad del '.$other->periodLabel().': corrige las fechas de una de las dos.';
    }
}
