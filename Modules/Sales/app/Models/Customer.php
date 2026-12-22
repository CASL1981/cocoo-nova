<?php

declare(strict_types=1);

namespace Modules\Sales\App\Models;

use App\Contracts\HasToggleableStatus;
use App\Enums\IdentityDocumentType;
use App\Enums\PersonType;
use App\Enums\RiskLevel;
use App\Models\CharacteristicOption;
use App\Models\GeographicLocation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Sales\App\Enums\CustomerChannel;
use Modules\Sales\App\Enums\CustomerLinkedBy;
use Modules\Sales\App\Enums\CustomerStatus;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\Database\Factories\CustomerFactory;

/**
 * Cliente de la empresa (módulo Ventas).
 *
 * Guarda los datos básicos, el "espacio reservado" del formato que diligencia la empresa (asociado, vinculado
 * por, listado de precio, canal y segmento comercial) y el resumen de la versión vigente (riesgo, PEP, próxima
 * actualización). Cada vinculación o actualización es una CustomerVersion con la foto completa del formulario.
 *
 * Tabla: sales_customers. Escritura de los datos por SaveCustomerVersion. Mientras el cliente nunca se ha
 * aprobado, sus datos básicos, riesgo y PEP se copian del Borrador.
 *
 * @property int $id
 * @property PersonType $person_type
 * @property IdentityDocumentType $document_type
 * @property string $identification Número sin dígito de verificación (único, incluidos eliminados).
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address
 * @property int|null $municipality_id
 * @property bool $is_associate Asociado de la cooperativa: siempre PEP; lo aprueba el Consejo de Administración.
 * @property CustomerLinkedBy $linked_by
 * @property string|null $linker_name
 * @property string|null $price_list Texto de la característica customer_price_list (vacío en la carga inicial).
 * @property CustomerChannel|null $channel
 * @property string|null $commercial_segment Texto de la característica customer_commercial_segment.
 * @property CarbonImmutable|null $linked_on Fecha de vinculación.
 * @property CustomerStatus $status
 * @property int|null $current_version_id
 * @property RiskLevel|null $risk_level
 * @property bool $is_pep
 * @property CarbonImmutable|null $next_update_on
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read CustomerVersion|null $currentVersion
 * @property-read CustomerVersion|null $openVersion
 * @property-read Collection<int, CustomerLegacyUpdate> $legacyUpdates
 */
final class Customer extends Model implements HasToggleableStatus
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    protected $table = 'sales_customers';

    /** Listado de precio del cliente (se guarda el texto de la opción). */
    public const PRICE_LIST_CHARACTERISTIC_CODE = 'customer_price_list';

    /** Segmento comercial del cliente (se guarda el texto de la opción). */
    public const COMMERCIAL_SEGMENT_CHARACTERISTIC_CODE = 'customer_commercial_segment';

    /**
     * Segmentos comerciales iniciales: el servicio que presta el cliente. CustomerSeeder normaliza a estos
     * textos el "servicio prestado" de la base de clientes; se administran en Características.
     *
     * @var list<string>
     */
    public const SEGMENTS = ['Ambulatorio', 'Ambulatorio e intrahospitalario', 'Hospitalario', 'Veterinaria'];

    /**
     * Campos del espacio reservado de la empresa: los diligencia el funcionario, nunca el cliente.
     *
     * @var list<string>
     */
    public const INTERNAL_FIELDS = ['is_associate', 'linked_by', 'linker_name', 'price_list', 'channel', 'commercial_segment'];

    protected $fillable = [
        'person_type', 'document_type', 'identification', 'name', 'email', 'phone', 'address', 'municipality_id',
        ...self::INTERNAL_FIELDS,
        'linked_on', 'status', 'current_version_id', 'risk_level', 'is_pep', 'next_update_on',
    ];

    /** Meses de vigencia del formato aprobado: la próxima actualización vence a los 12 meses de la aprobación. */
    public const UPDATE_PERIOD_MONTHS = 12;

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }

    protected function casts(): array
    {
        return [
            'person_type' => PersonType::class,
            'document_type' => IdentityDocumentType::class,
            'is_associate' => 'boolean',
            'linked_by' => CustomerLinkedBy::class,
            'channel' => CustomerChannel::class,
            'status' => CustomerStatus::class,
            'risk_level' => RiskLevel::class,
            'is_pep' => 'boolean',
            'next_update_on' => 'date',
            'linked_on' => 'date',
        ];
    }

    /** @return HasMany<CustomerVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(CustomerVersion::class);
    }

    /** @return BelongsTo<CustomerVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(CustomerVersion::class, 'current_version_id');
    }

    /**
     * Versión en trámite (Borrador o en revisión): a lo sumo una por cliente.
     *
     * @return HasOne<CustomerVersion, $this>
     */
    public function openVersion(): HasOne
    {
        return $this->hasOne(CustomerVersion::class)->whereIn('status', CustomerVersionStatus::open())->latestOfMany('number');
    }

    /**
     * Última versión por número (incluidas las cerradas): la que se corrige si fue rechazada.
     *
     * @return HasOne<CustomerVersion, $this>
     */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(CustomerVersion::class)->latestOfMany('number');
    }

    /** Ya tiene una versión (solicitud) creada en el año calendario: solo se diligencia una por año. */
    public function hasVersionInYear(int $year): bool
    {
        return $this->versions()->whereYear('created_at', $year)->exists();
    }

    /**
     * Alguna vez tuvo un formato aprobado (vigente, vencido o del sistema anterior): la siguiente solicitud es una
     * actualización de datos; si no, una vinculación.
     */
    public function hasApprovedForm(): bool
    {
        return $this->current_version_id !== null
            || $this->versions()->where('status', CustomerVersionStatus::Approved)->exists()
            || $this->legacyUpdates()->exists();
    }

    /**
     * Años actualizados en el sistema anterior (carga inicial).
     *
     * @return HasMany<CustomerLegacyUpdate, $this>
     */
    public function legacyUpdates(): HasMany
    {
        return $this->hasMany(CustomerLegacyUpdate::class)->orderByDesc('year');
    }

    /** @return BelongsTo<GeographicLocation, $this> */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class)->withTrashed();
    }

    /**
     * La identificación y el tipo de persona ya no cambian: el cliente tuvo un formato aprobado.
     * Mientras solo tenga su primer Borrador se pueden corregir.
     */
    public function isIdentityLocked(): bool
    {
        return $this->current_version_id !== null;
    }

    /**
     * Se puede eliminar: nunca tuvo un formato aprobado y sigue Pendiente o Rechazado (un error de registro).
     * Los clientes activos o inactivos de la carga inicial no se eliminan aunque no tengan formato digital.
     */
    public function canBeDeleted(): bool
    {
        return ! $this->isIdentityLocked() && in_array($this->status, [CustomerStatus::Pending, CustomerStatus::Rejected], true);
    }

    /** Alterna Activo ↔ Inactivo; un cliente Pendiente o Rechazado no cambia (lo decide su formato). */
    public function toggleStatus(): void
    {
        $this->status = match ($this->status) {
            CustomerStatus::Active => CustomerStatus::Inactive,
            CustomerStatus::Inactive => CustomerStatus::Active,
            default => $this->status,
        };
        $this->save();
    }

    /** Solo un cliente Activo o Inactivo cambia de estado con el botón. */
    public function canToggleStatus(): bool
    {
        return in_array($this->status, [CustomerStatus::Active, CustomerStatus::Inactive], true);
    }

    /**
     * Búsqueda por palabras en el nombre o por la identificación.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        foreach (preg_split('/\s+/u', trim($term), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('identification', 'like', $like));
        }
    }

    /**
     * Listados de precio activos, más el ya guardado aunque se haya inactivado.
     *
     * @return array<string, string>
     */
    public static function priceListOptions(?string $keep = null): array
    {
        return CharacteristicOption::forCharacteristicCode(self::PRICE_LIST_CHARACTERISTIC_CODE, $keep)->all();
    }

    /**
     * Segmentos comerciales activos, más el ya guardado aunque se haya inactivado.
     *
     * @return array<string, string>
     */
    public static function segmentOptions(?string $keep = null): array
    {
        return CharacteristicOption::forCharacteristicCode(self::COMMERCIAL_SEGMENT_CHARACTERISTIC_CODE, $keep)->all();
    }
}
