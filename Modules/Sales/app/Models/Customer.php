<?php

declare(strict_types=1);

namespace Modules\Sales\App\Models;

use App\Contracts\HasToggleableStatus;
use App\Enums\IdentityDocumentType;
use App\Enums\PersonType;
use App\Enums\RiskLevel;
use App\Enums\UserStatus;
use App\Models\CharacteristicOption;
use App\Models\GeographicLocation;
use App\Models\User;
use App\Settings\CompanySettings;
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
use Modules\Sales\App\Enums\CustomerContactRole;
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
 * @property int|null $seller_id Usuario vendedor (vinculado por vendedor).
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
    public const INTERNAL_FIELDS = ['is_associate', 'linked_by', 'linker_name', 'seller_id', 'price_list', 'channel', 'commercial_segment'];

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
     * Puede recibir el enlace para diligenciar el formato (fase 3): con un formato aprobado (actualización anual) o, si
     * Datos de la empresa lo permite (customer_invitation_without_approved_form, encendido por defecto), también sin
     * él (primer formato; por ejemplo, los clientes de la carga inicial sin formato digital).
     */
    /**
     * Motivo por el que el formato no se puede editar (null = hay un Borrador). Lo muestra el botón Editar del
     * listado en lugar de un 403: solo se edita el formato en Borrador.
     */
    public function editBlockReason(): ?string
    {
        if ($this->trashed()) {
            return 'El cliente está eliminado: restáuralo para editarlo.';
        }

        $open = $this->openVersion;

        return match (true) {
            $open?->isDraft() === true => null,
            $open !== null => "El formato está en estado «{$open->status->label()}»: solo se edita en Borrador. Si hay que corregirlo, devuélvelo a Borrador desde el detalle.",
            default => 'El cliente no tiene un formato en Borrador. Ábrelo desde el detalle (Actualización anual o Diligenciar formato).',
        };
    }

    public function canReceiveFormLink(): bool
    {
        return $this->hasApprovedForm() || app(CompanySettings::class)->customer_invitation_without_approved_form;
    }

    /**
     * Correo propuesto para el enlace: el de facturación electrónica de la versión de trabajo, o el del cliente.
     */
    public function preferredContactEmail(): ?string
    {
        $versionId = $this->openVersion()->value('id') ?? $this->current_version_id;
        $billing = $versionId === null ? null : CustomerContact::query()->where('customer_version_id', $versionId)
            ->where('role', CustomerContactRole::Billing)->whereNotNull('email')->value('email');

        return $billing ?? $this->email;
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

    /**
     * Vendedor que vincula al cliente (usuario de la aplicación). Recibe el aviso cuando el cliente firma por el enlace.
     *
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /**
     * Vendedores para el espacio reservado: usuarios activos cuyo empleado tiene un cargo de vendedor
     * (CompanySettings::customerSellerPositions; sin cargos configurados, cualquier usuario activo), por nombre, más el
     * ya guardado aunque haya cambiado de cargo o se haya inactivado.
     *
     * @return array<int, string> id => nombre completo
     */
    public static function sellerOptions(?int $keepId = null): array
    {
        return User::query()
            ->where(function (Builder $query) use ($keepId): void {
                $positions = app(CompanySettings::class)->customerSellerPositions();
                $query->where('status', UserStatus::Active)
                    ->when($positions !== [], fn (Builder $active) => $active->whereHas('employee', fn (Builder $employee) => $employee->whereIn('position_id', $positions)));

                if ($keepId !== null) {
                    $query->orWhere('id', $keepId);
                }
            })
            ->orderBy('name')->orderBy('lastname')
            ->get(['id', 'name', 'lastname'])
            ->mapWithKeys(fn (User $user) => [$user->id => $user->fullName()])
            ->all();
    }

    /** Nombre de quien vincula para pantallas y PDF: el vendedor elegido o el nombre guardado. */
    public function linkerLabel(): ?string
    {
        return $this->seller?->fullName() ?? $this->linker_name;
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
