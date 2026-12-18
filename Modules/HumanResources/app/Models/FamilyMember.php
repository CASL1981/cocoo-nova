<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Models;

use App\Enums\IdentityDocumentType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\HumanResources\Database\Factories\FamilyMemberFactory;

/**
 * Familiar del empleado (hoja de vida → Grupo familiar). Identificación y nombre únicos por empleado entre los no
 * eliminados (SaveFamilyMember). La enfermedad es dato sensible (employees-process).
 *
 * @property int $id
 * @property int $employee_id
 * @property IdentityDocumentType|null $document_type
 * @property string|null $identification
 * @property string $name
 * @property string $kinship
 * @property CarbonImmutable $birth_date
 * @property string|null $education_level
 * @property string|null $profession
 * @property string|null $occupation
 * @property string|null $company
 * @property string|null $phone
 * @property string|null $illness
 */
final class FamilyMember extends Model
{
    /** @use HasFactory<FamilyMemberFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Característica de Talento Humano con los parentescos. */
    public const KINSHIP_CODE = 'hr_kinship';

    protected $table = 'hr_family_members';

    protected $fillable = [
        'employee_id', 'document_type', 'identification', 'name', 'kinship', 'birth_date', 'education_level',
        'profession', 'occupation', 'company', 'phone', 'illness',
    ];

    protected static function newFactory(): FamilyMemberFactory
    {
        return FamilyMemberFactory::new();
    }

    protected function casts(): array
    {
        return ['document_type' => IdentityDocumentType::class, 'birth_date' => 'date'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Otro familiar no eliminado del mismo empleado con la misma identificación o el mismo nombre (RN-12); null si no
     * hay. Lo usan SaveFamilyMember y la restauración (FamilyMemberPolicy).
     */
    public function duplicateMessage(): ?string
    {
        return match ($this->duplicateField()) {
            'identification' => 'El empleado ya tiene un familiar con esta identificación.',
            'name' => 'El empleado ya tiene un familiar con este nombre.',
            default => null,
        };
    }

    /** Campo repetido ('identification' o 'name'), o null. */
    public function duplicateField(): ?string
    {
        $others = self::query()->where('employee_id', $this->employee_id)->when($this->exists, fn ($query) => $query->whereKeyNot($this->id));

        if ($this->identification !== null && (clone $others)->where('identification', $this->identification)->exists()) {
            return 'identification';
        }

        return (clone $others)->whereRaw('UPPER(name) = ?', [mb_strtoupper($this->name)])->exists() ? 'name' : null;
    }

    /** Edad cumplida hoy. */
    public function age(): int
    {
        return (int) $this->birth_date->diffInYears(now());
    }
}
