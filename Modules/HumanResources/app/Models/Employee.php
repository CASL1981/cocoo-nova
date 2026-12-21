<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Models;

use App\Contracts\HasToggleableStatus;
use App\Enums\IdentityDocumentType;
use App\Enums\Status;
use App\Models\GeographicLocation;
use App\Models\ServicePoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\HumanResources\App\Actions\SyncEmployeeUser;
use Modules\HumanResources\App\Enums\BloodType;
use Modules\HumanResources\App\Enums\ContractStatus;
use Modules\HumanResources\App\Enums\Gender;
use Modules\HumanResources\App\Enums\MilitaryCardClass;
use Modules\HumanResources\Database\Factories\EmployeeFactory;

/**
 * Empleado de la empresa (Talento Humano, doc/especificacion-talento-humano.md).
 *
 * Es independiente del usuario del sistema: `user_id` lo enlaza de forma opcional y le da al usuario su cargo
 * (User::positionName()). El área del empleado es el proceso de su cargo. Los empleados no se eliminan: se inactivan.
 *
 * Tabla hr_employees. Escritura con SaveEmployee (pantalla, importación y carga inicial).
 *
 * @property int $id
 * @property int|null $user_id
 * @property IdentityDocumentType $document_type
 * @property string $identification Única incluidos los eliminados.
 * @property int|null $expedition_municipality_id
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string|null $institutional_email Correo institucional; si existe es el de ingreso al sistema.
 * @property string|null $housing_type Texto de la opción de hr_housing_type.
 * @property string|null $address
 * @property string|null $neighborhood
 * @property string|null $photo_path Foto en el disco privado; solo la asigna SaveEmployeePhoto.
 * @property int|null $stratum
 * @property string|null $mobile_phone
 * @property string|null $emergency_phone
 * @property int|null $residence_municipality_id
 * @property Gender|null $gender
 * @property CarbonImmutable|null $birth_date
 * @property int|null $birth_municipality_id
 * @property BloodType|null $blood_type
 * @property string|null $marital_status Texto de la opción de hr_marital_status.
 * @property int $children_count
 * @property string|null $military_card_number
 * @property MilitaryCardClass|null $military_card_class
 * @property string|null $military_district
 * @property int $position_id
 * @property int $service_point_id
 * @property bool $is_pep
 * @property bool $manages_public_resources
 * @property list<string>|null $population_groups
 * @property Status $status
 */
final class Employee extends Model implements HasToggleableStatus
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Características de Talento Humano que alimentan los selects del empleado (se guarda el texto de la opción). */
    public const HOUSING_TYPE_CODE = 'hr_housing_type';

    public const MARITAL_STATUS_CODE = 'hr_marital_status';

    /** Grupos de población especial de los datos demográficos (dato sensible, population_groups). */
    public const POPULATION_GROUP_CODE = 'hr_population_group';

    /** Carpeta de las fotos en el disco privado (local): no tienen URL pública (decisión del 2026-12-21). */
    public const PHOTO_DIRECTORY = 'human-resources/employees';

    /** Foto como data URI para el formulario y el PDF (sin URL pública), o null si no tiene o el archivo falta. */
    public function photoDataUri(): ?string
    {
        $disk = Storage::disk('local');

        if ($this->photo_path === null || ! $disk->exists($this->photo_path)) {
            return null;
        }

        return 'data:'.$disk->mimeType($this->photo_path).';base64,'.base64_encode((string) $disk->get($this->photo_path));
    }

    protected $table = 'hr_employees';

    protected $fillable = [
        'user_id', 'document_type', 'identification', 'expedition_municipality_id', 'first_name', 'last_name', 'email', 'institutional_email',
        'housing_type', 'address', 'neighborhood', 'stratum', 'mobile_phone', 'emergency_phone', 'residence_municipality_id',
        'gender', 'birth_date', 'birth_municipality_id', 'blood_type', 'marital_status', 'children_count',
        'military_card_number', 'military_card_class', 'military_district', 'position_id', 'service_point_id',
        'is_pep', 'manages_public_resources', 'population_groups', 'status',
    ];

    protected function casts(): array
    {
        return [
            'document_type' => IdentityDocumentType::class,
            'gender' => Gender::class,
            'blood_type' => BloodType::class,
            'military_card_class' => MilitaryCardClass::class,
            'birth_date' => 'date',
            'stratum' => 'integer',
            'children_count' => 'integer',
            'is_pep' => 'boolean',
            'manages_public_resources' => 'boolean',
            'population_groups' => 'array',
            'status' => Status::class,
        ];
    }

    protected static function newFactory(): EmployeeFactory
    {
        return EmployeeFactory::new();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<FamilyMember, $this> */
    public function familyMembers(): HasMany
    {
        return $this->hasMany(FamilyMember::class);
    }

    /** @return HasMany<WorkExperience, $this> */
    public function workExperiences(): HasMany
    {
        return $this->hasMany(WorkExperience::class);
    }

    /** @return HasMany<AcademicRecord, $this> */
    public function academicRecords(): HasMany
    {
        return $this->hasMany(AcademicRecord::class);
    }

    /** @return HasMany<Evaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    /** @return HasMany<Contract, $this> */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /**
     * Contrato activo del empleado (como máximo uno, RN-05).
     *
     * @return HasOne<Contract, $this>
     */
    public function activeContract(): HasOne
    {
        return $this->hasOne(Contract::class)->where('status', ContractStatus::Active);
    }

    /** Tiene un contrato activo: no se puede inactivar (primero se termina el contrato) ni recibir otro. */
    public function hasActiveContract(): bool
    {
        return $this->contracts()->where('status', ContractStatus::Active)->exists();
    }

    /**
     * Cargo (opción de la característica Cargos), incluido si se eliminó después.
     *
     * @return BelongsTo<HrCharacteristicOption, $this>
     */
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
    public function expeditionMunicipality(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class, 'expedition_municipality_id');
    }

    /** @return BelongsTo<GeographicLocation, $this> */
    public function residenceMunicipality(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class, 'residence_municipality_id');
    }

    /** @return BelongsTo<GeographicLocation, $this> */
    public function birthMunicipality(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class, 'birth_municipality_id');
    }

    /**
     * Correo con el que el empleado ingresa al sistema: el institucional si tiene uno asignado; si no, el personal
     * (decisión del 2026-12-16). Ej.: Coordinador de Talento Humano → talentohumano@empresa; auxiliar sin correo
     * institucional → su correo personal.
     */
    public function loginEmail(): string
    {
        return $this->institutional_email ?: $this->email;
    }

    /** Nombres y apellidos. */
    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function isActive(): bool
    {
        return $this->status === Status::Active;
    }

    /**
     * Otro empleado ACTIVO que ya usa este correo institucional (sin distinguir mayúsculas), o null. El correo
     * institucional es único entre activos: lo usan SaveEmployee al guardar y EmployeePolicy::toggle al reactivar
     * (un reingreso cuyo correo quedó con su reemplazo; decisión del 2026-12-18).
     */
    public static function activeWithInstitutionalEmail(?string $email, ?int $exceptId = null): ?self
    {
        if ($email === null || trim($email) === '') {
            return null;
        }

        return self::query()->where('status', Status::Active)
            ->whereRaw('LOWER(institutional_email) = ?', [mb_strtolower(trim($email))])
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->first();
    }

    /** Empleado activo que ya tiene el correo institucional de este (impide reactivarlo), o null. */
    public function institutionalEmailHolder(): ?self
    {
        return self::activeWithInstitutionalEmail($this->institutional_email, $this->id);
    }

    public function toggleStatus(): void
    {
        $this->status = $this->isActive() ? Status::Inactive : Status::Active;
        $this->save();

        // Retiro: inactivar el empleado inactiva su usuario del sistema (reactivarlo no reactiva el usuario).
        (new SyncEmployeeUser)->execute($this);
    }

    /**
     * Búsqueda por palabras en nombres, apellidos e identificación: cada palabra debe aparecer en alguno de los tres
     * (los OR van agrupados, así la búsqueda nunca se sale de otros filtros de la consulta).
     *
     * @param  Builder<Employee>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        foreach (preg_split('/\s+/u', trim((string) $term), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(fn (Builder $inner) => $inner->where('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)->orWhere('identification', 'like', $like));
        }
    }
}
