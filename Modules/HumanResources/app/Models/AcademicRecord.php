<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\HumanResources\Database\Factories\AcademicRecordFactory;

/**
 * Información académica del empleado (hoja de vida). Nivel educativo y modalidad guardan el texto de la opción de
 * su característica de Talento Humano.
 *
 * @property int $id
 * @property int $employee_id
 * @property string $education_level
 * @property string|null $academic_modality
 * @property bool $graduated
 * @property string|null $degree
 * @property string $institution
 * @property string|null $duration
 * @property CarbonImmutable|null $completion_date
 * @property string|null $professional_card
 */
final class AcademicRecord extends Model
{
    /** @use HasFactory<AcademicRecordFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Niveles educativos (también los usa el grupo familiar). */
    public const EDUCATION_LEVEL_CODE = 'hr_education_level';

    public const MODALITY_CODE = 'hr_academic_modality';

    protected $table = 'hr_academic_records';

    protected $fillable = [
        'employee_id', 'education_level', 'academic_modality', 'graduated', 'degree', 'institution', 'duration',
        'completion_date', 'professional_card',
    ];

    protected static function newFactory(): AcademicRecordFactory
    {
        return AcademicRecordFactory::new();
    }

    protected function casts(): array
    {
        return ['graduated' => 'boolean', 'completion_date' => 'date'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
