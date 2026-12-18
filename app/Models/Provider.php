<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\IdentityDocumentType;
use App\Enums\PersonType;
use App\Enums\ProviderContactRole;
use App\Enums\ProviderFormStatus;
use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Enums\ProviderVersionStatus;
use App\Enums\RiskLevel;
use App\Settings\CompanySettings;
use Carbon\CarbonImmutable;
use Database\Factories\ProviderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;

/**
 * Proveedor (tercero) transversal, único por identificación.
 *
 * Guarda los datos básicos (contacto y ubicación) y el resumen de la versión vigente del
 * FO-300-01 (riesgo, PEP, próxima actualización). El formato solo lo diligencian los
 * proveedores con compras mayores a 2 SMMLV y los comerciales; los demás son "básicos".
 * Cada proceso que le compra tiene su propia vinculación (ProviderLinkage).
 *
 * Tabla: providers. Los campos de resumen (risk_level, is_pep, next_update_on, current_version_id)
 * solo los escribe ProviderWorkflow al aprobar una versión; los básicos, SaveProviderBasic o el seeder.
 *
 * @property int $id
 * @property PersonType $person_type Natural o jurídica (define el formato: FO-300-01 o FO-300-37).
 * @property IdentityDocumentType $document_type
 * @property string $identification Número de identificación sin dígito de verificación; único.
 * @property string $name Nombre o razón social.
 * @property string|null $email Correo de contacto (dato básico, para proveedores sin formato).
 * @property string|null $phone
 * @property string|null $address
 * @property int|null $municipality_id Ciudad en geographic_locations.
 * @property string|null $contact_name Persona de contacto del proveedor básico.
 * @property int|null $current_version_id Versión aprobada vigente del FO-300-01; null = sin formato vigente (básico).
 * @property RiskLevel|null $risk_level Nivel de riesgo copiado de la versión vigente.
 * @property bool $is_pep Copiado de la versión vigente: el proveedor (o alguien de su entorno) es PEP.
 * @property CarbonImmutable|null $next_update_on Fecha en que vence la actualización anual (aprobación + 12 meses).
 */
final class Provider extends Model
{
    /** @use HasFactory<ProviderFactory> */
    use HasFactory;

    use SoftDeletes;
    use Userstamps;

    /**
     * Meses de vigencia de una versión aprobada antes de exigir la actualización anual.
     * next_update_on = fecha de aprobación + 12 meses (ej. aprobada el 15/03/2026 → vence el 15/03/2027).
     */
    public const UPDATE_PERIOD_MONTHS = 12;

    protected $fillable = [
        'person_type', 'document_type', 'identification', 'name', 'email', 'phone', 'address',
        'municipality_id', 'contact_name', 'current_version_id', 'risk_level', 'is_pep', 'next_update_on',
    ];

    protected function casts(): array
    {
        return [
            'person_type' => PersonType::class,
            'document_type' => IdentityDocumentType::class,
            'risk_level' => RiskLevel::class,
            'is_pep' => 'boolean',
            'next_update_on' => 'date',
        ];
    }

    /**
     * Ciudad del proveedor básico; incluye ubicaciones eliminadas para no perder el dato histórico.
     *
     * @return BelongsTo<GeographicLocation, $this>
     */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class, 'municipality_id')->withTrashed();
    }

    /**
     * Todas las versiones del FO-300-01 (una por año calendario como máximo).
     *
     * @return HasMany<ProviderVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ProviderVersion::class);
    }

    /**
     * Versión aprobada vigente.
     *
     * @return BelongsTo<ProviderVersion, $this>
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(ProviderVersion::class, 'current_version_id');
    }

    /**
     * Versión en trámite (Borrador o en revisión); como máximo hay una.
     * Si por error hubiera varias, toma la de mayor número.
     *
     * @return HasOne<ProviderVersion, $this>
     */
    public function openVersion(): HasOne
    {
        return $this->hasOne(ProviderVersion::class)->whereIn('status', ProviderVersionStatus::open())->latestOfMany('number');
    }

    /**
     * Último FO-300-01 aprobado (vigente, vencido o histórico del sistema anterior), el de mayor número. Lo usan
     * los reportes de proveedores cuando no hay versión vigente (2026-12-14).
     *
     * @return HasOne<ProviderVersion, $this>
     */
    public function latestApprovedVersion(): HasOne
    {
        return $this->hasOne(ProviderVersion::class)->ofMany(['number' => 'max'],
            fn (Builder $query) => $query->where('status', ProviderVersionStatus::Approved));
    }

    /**
     * Última versión del formato (cualquier estado, la de mayor número): la rechazada se corrige sobre ella.
     *
     * @return HasOne<ProviderVersion, $this>
     */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(ProviderVersion::class)->latestOfMany('number');
    }

    /**
     * Vinculaciones por proceso (administrativo y comercial), una fila por proceso.
     *
     * @return HasMany<ProviderLinkage, $this>
     */
    public function linkages(): HasMany
    {
        return $this->hasMany(ProviderLinkage::class);
    }

    /**
     * Años en que el proveedor actualizó en el sistema anterior (solo fecha, sin formato digital).
     *
     * @return HasMany<ProviderLegacyUpdate, $this>
     */
    public function legacyUpdates(): HasMany
    {
        return $this->hasMany(ProviderLegacyUpdate::class);
    }

    /**
     * Correo propuesto para escribirle al proveedor (orden de compra, enlace de actualización del FO-300-01), en orden de
     * preferencia: representante de ventas del FO-300-01 vigente, jefe comercial y correo general del proveedor; null si
     * ninguno tiene correo. La pantalla lo muestra prellenado y el usuario lo puede cambiar.
     */
    public function preferredContactEmail(): ?string
    {
        $this->loadMissing('currentVersion.contacts');
        $contacts = $this->currentVersion->contacts ?? collect();

        foreach ([ProviderContactRole::SalesRepresentative, ProviderContactRole::SalesManager] as $role) {
            $email = $contacts->first(fn ($contact) => $contact->role === $role && filled($contact->email))?->email;

            if ($email !== null) {
                return $email;
            }
        }

        return filled($this->email) ? $this->email : null;
    }

    /**
     * Tiene algún FO-300-01 aprobado: el vigente, uno vencido o uno de años anteriores cargado del sistema
     * anterior (versión histórica). Una nueva solicitud de este proveedor es "Actualización de datos", no
     * "Vinculación" (2026-12-14).
     */
    public function hasApprovedForm(): bool
    {
        return $this->current_version_id !== null
            || $this->versions()->where('status', ProviderVersionStatus::Approved)->exists();
    }

    /**
     * Se le puede enviar el enlace para diligenciar y firmar el FO-300-01 sin usuario: si tiene un formato aprobado
     * (actualización) o, con CompanySettings::provider_invitation_without_approved_form encendido (defecto,
     * 2026-12-18), también sin él (su primer formato: vinculación). Las demás condiciones (permisos, regla anual,
     * Borrador) las revisa ProviderLinkagePolicy::inviteProvider.
     */
    public function canReceiveFormLink(): bool
    {
        return app(CompanySettings::class)->provider_invitation_without_approved_form || $this->hasApprovedForm();
    }

    /**
     * Regla anual: un proveedor tiene como máximo una solicitud de FO-300-01 por año calendario
     * (vinculación o actualización). Si se rechaza, se corrige esa misma versión.
     *
     * El año se toma de la fecha de creación de la versión (created_at), sin importar su estado;
     * no cuenta los años del sistema anterior (provider_legacy_updates).
     */
    public function hasVersionInYear(int $year): bool
    {
        return $this->versions()->whereYear('created_at', $year)->exists();
    }

    /**
     * Versión sobre la que se firma: la que está en trámite o, si una vinculación espera aprobación
     * sin versión nueva (otro proceso se vinculó en el mismo año del formato), la vigente.
     * Requiere openVersion, currentVersion y linkages cargadas.
     *
     * Devuelve null si no hay nada que firmar (sin versión en trámite y sin vinculaciones Pendientes).
     */
    public function reviewVersion(): ?ProviderVersion
    {
        if ($this->openVersion !== null) {
            return $this->openVersion;
        }

        $waiting = $this->linkages->contains(fn (ProviderLinkage $linkage): bool => $linkage->status === ProviderLinkageStatus::Pending);

        return $waiting ? $this->currentVersion : null;
    }

    /**
     * Proveedores con una vinculación activa en el proceso indicado (para OC y listas de precios).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActiveFor(Builder $query, ProviderScope $scope): Builder
    {
        return $query->whereHas('linkages', fn (Builder $q) => $q->where('scope', $scope)->where('status', ProviderLinkageStatus::Active));
    }

    /**
     * Situación frente al FO-300-01. Requiere la relación openVersion cargada (o la consulta).
     *
     * - Sin versión vigente: En trámite si hay una versión abierta; si no, Sin FO-300-01.
     * - Con versión vigente: Vencido si next_update_on ya llegó (ver updateIsDue()); si no, Vigente.
     */
    public function formStatus(): ProviderFormStatus
    {
        if ($this->current_version_id === null) {
            return $this->openVersion !== null ? ProviderFormStatus::InProgress : ProviderFormStatus::None;
        }

        return $this->updateIsDue() ? ProviderFormStatus::Expired : ProviderFormStatus::Current;
    }

    /**
     * La identificación ya no se cambia: el proveedor tiene un formato aprobado o una vinculación
     * aprobada (Activa o Inactiva: proveedor básico ya en uso). Una vinculación solo Pendiente
     * o Rechazada no bloquea.
     */
    public function isIdentityLocked(): bool
    {
        return $this->current_version_id !== null
            || $this->linkages()->whereIn('status', [ProviderLinkageStatus::Active, ProviderLinkageStatus::Inactive])->exists();
    }

    /**
     * La actualización anual del FO-300-01 está vencida: hoy es igual o posterior a next_update_on.
     * Ej.: next_update_on = 15/03/2027 → el 14/03/2027 no está vencida; desde el 15/03/2027 sí.
     * Sin next_update_on (proveedor sin formato aprobado) nunca está vencida.
     */
    public function updateIsDue(): bool
    {
        return $this->next_update_on !== null && $this->next_update_on->lte(today());
    }
}
