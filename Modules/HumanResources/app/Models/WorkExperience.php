<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Models;

use App\Models\GeographicLocation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\HumanResources\App\Enums\CompanyNature;
use Modules\HumanResources\Database\Factories\WorkExperienceFactory;

/**
 * Experiencia laboral del empleado (hoja de vida). end_date vacío = trabajo actual; el tiempo de servicio se calcula
 * de las fechas (no se guarda). El salario es dato sensible (employees-process).
 *
 * @property int $id
 * @property int $employee_id
 * @property string $company
 * @property CompanyNature $nature
 * @property string $position
 * @property string|null $immediate_supervisor
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 * @property int|null $municipality_id
 * @property string|null $phone
 * @property string|null $contract_type
 * @property int|null $salary
 * @property string|null $main_duties
 * @property string|null $reason_for_leaving
 */
final class WorkExperience extends Model
{
    /** @use HasFactory<WorkExperienceFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Característica de Talento Humano con los tipos de contrato (se guarda el texto de la opción). */
    public const CONTRACT_TYPE_CODE = 'hr_contract_type';

    protected $table = 'hr_work_experiences';

    protected $fillable = [
        'employee_id', 'company', 'nature', 'position', 'immediate_supervisor', 'start_date', 'end_date', 'municipality_id', 'phone',
        'contract_type', 'salary', 'main_duties', 'reason_for_leaving',
    ];

    protected static function newFactory(): WorkExperienceFactory
    {
        return WorkExperienceFactory::new();
    }

    protected function casts(): array
    {
        return ['nature' => CompanyNature::class, 'start_date' => 'date', 'end_date' => 'date', 'salary' => 'integer'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<GeographicLocation, $this> */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class, 'municipality_id');
    }

    /** Ciudad con su departamento: "Montería (Córdoba)"; null si no se informó. */
    public function placeLabel(): ?string
    {
        $city = $this->municipality;

        return $city === null ? null : $city->name.($city->parent ? " ({$city->parent->name})" : '');
    }

    /**
     * Tiempo de servicio desde el inicio hasta el retiro (o hoy si es el trabajo actual). Ej.: "2 años y 3 meses".
     */
    public function serviceTime(): string
    {
        $months = (int) $this->start_date->diffInMonths($this->end_date ?? now());
        [$years, $rest] = [intdiv($months, 12), $months % 12];

        $parts = array_filter([
            $years > 0 ? $years.' '.($years === 1 ? 'año' : 'años') : null,
            $rest > 0 ? $rest.' '.($rest === 1 ? 'mes' : 'meses') : null,
        ]);

        return $parts === [] ? 'Menos de un mes' : implode(' y ', $parts);
    }
}
