<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Models;

use App\Models\GeographicLocation;
use App\Models\ServicePoint;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\HumanResources\App\Enums\ContractStatus;
use Modules\HumanResources\App\Enums\ContractType;
use Modules\HumanResources\Database\Factories\ContractFactory;

/**
 * Contrato de trabajo de un empleado (Talento Humano, fase 4; doc/especificacion-talento-humano.md §3.4).
 *
 * Se identifica en rutas y PDF por su uuid (RN-07). Un solo contrato activo por empleado (RN-05) y nunca se elimina:
 * se termina con fecha y motivo de retiro, y se reabre si el empleado no tiene otro activo. Escritura en
 * ContractWorkflow. El salario es un dato sensible (employees-process). Su seguridad social y novedades están en
 * ContractNovelty (fase 5).
 *
 * @property int $id
 * @property string $uuid
 * @property int $employee_id
 * @property string $identification
 * @property string $full_name
 * @property ContractType $contract_type
 * @property CarbonImmutable $hiring_date
 * @property CarbonImmutable|null $end_date
 * @property int $position_id
 * @property string $position_name
 * @property int $service_point_id
 * @property int $work_municipality_id
 * @property int|null $probation_days
 * @property int $salary
 * @property string|null $work_schedule Texto de la opción de hr_work_schedule.
 * @property string|null $job Labor contratada con su verbo ("duren las vacaciones del funcionario X").
 * @property string|null $functions Labores para las que se contrata (término fijo; propuestas desde el cargo).
 * @property string|null $observations
 * @property ContractStatus $status
 * @property CarbonImmutable|null $retired_on
 * @property string|null $retirement_reason
 */
final class Contract extends Model
{
    /** @use HasFactory<ContractFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Característica de Talento Humano con las jornadas de trabajo (se guarda el texto de la opción). */
    public const WORK_SCHEDULE_CODE = 'hr_work_schedule';

    protected $table = 'hr_contracts';

    protected $fillable = [
        'employee_id', 'identification', 'full_name', 'contract_type', 'hiring_date', 'end_date', 'position_id', 'position_name',
        'service_point_id', 'work_municipality_id', 'probation_days', 'salary', 'work_schedule', 'job', 'functions', 'observations',
        'status', 'retired_on', 'retirement_reason',
    ];

    protected static function booted(): void
    {
        // El uuid lo asigna el modelo al crear: es la clave pública del contrato (rutas y PDF).
        self::creating(function (Contract $contract): void {
            $contract->uuid = $contract->uuid ?: (string) Str::uuid();
        });
    }

    protected static function newFactory(): ContractFactory
    {
        return ContractFactory::new();
    }

    protected function casts(): array
    {
        return [
            'contract_type' => ContractType::class,
            'status' => ContractStatus::class,
            'hiring_date' => 'date',
            'end_date' => 'date',
            'retired_on' => 'date',
            'probation_days' => 'integer',
            'salary' => 'integer',
        ];
    }

    /** Las rutas reciben el uuid, nunca el id (RN-07). */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<HrCharacteristicOption, $this> */
    public function position(): BelongsTo
    {
        return $this->belongsTo(HrCharacteristicOption::class, 'position_id')->withTrashed();
    }

    /** @return BelongsTo<ServicePoint, $this> */
    public function servicePoint(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class)->withTrashed();
    }

    /** @return BelongsTo<GeographicLocation, $this> */
    public function workMunicipality(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class, 'work_municipality_id');
    }

    /** @return HasMany<ContractNovelty, $this> */
    public function novelties(): HasMany
    {
        return $this->hasMany(ContractNovelty::class);
    }

    public function isActive(): bool
    {
        return $this->status === ContractStatus::Active;
    }

    /**
     * Duración pactada de un contrato a término fijo, como se imprime en la cláusula QUINTA ("… por el término de X"):
     * meses completos desde el ingreso hasta el día siguiente a la terminación y, si sobran, los días.
     * Ej.: 01/02/2026 → 31/07/2026 = "6 mes(es)"; 01/02/2026 → 15/03/2026 = "1 mes(es) y 15 día(s)". Sin fecha de
     * terminación, null.
     */
    public function termLabel(): ?string
    {
        if ($this->end_date === null) {
            return null;
        }

        $end = $this->end_date->addDay();
        $months = (int) $this->hiring_date->diffInMonths($end);
        $days = (int) $this->hiring_date->addMonths($months)->diffInDays($end);

        return $days > 0 ? "{$months} mes(es) y {$days} día(s)" : "{$months} mes(es)";
    }
}
