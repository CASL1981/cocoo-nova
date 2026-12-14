<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Signable;
use App\Enums\IdentityDocumentType;
use App\Enums\PepType;
use App\Enums\PersonType;
use App\Enums\ProviderRequestType;
use App\Enums\ProviderVersionStatus;
use App\Enums\ResidenceZone;
use App\Enums\RiskLevel;
use App\Enums\SignatureStep;
use Carbon\CarbonImmutable;
use Database\Factories\ProviderVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;

/**
 * Versión del formato FO-300-01 (vinculación o actualización) con la foto completa del formulario.
 *
 * Solo se edita en Borrador; al aprobarse pasa a ser la versión vigente del proveedor y
 * queda inmutable como historial. Sus tablas hijas (contactos, accionistas, familiares PEP
 * y anexos) se copian al crear la siguiente actualización.
 *
 * Tabla: provider_versions. Escritura solo por SaveProviderVersion (datos), ManageProviderVersionLines
 * (líneas) y ProviderWorkflow (estados y firmas). Implementa Signable: sus firmas electrónicas viven
 * en electronic_signatures. El PDF lo arma ProviderVersionPdf (FO-300-01 natural / FO-300-37 jurídica).
 *
 * Montos: las cifras financieras son decimales en pesos colombianos con 2 decimales (cast decimal:2,
 * se leen como texto). Las fechas de firma (submitted_at, verified_at…) y los cargos (*_position)
 * los asigna el servidor; el cargo es el nombre del cargo del firmante en ese momento.
 *
 * @property int $id
 * @property int $provider_id
 * @property int $number Consecutivo de versión del proveedor (1, 2, 3…; no se reinicia por año).
 * @property ProviderRequestType $request_type Vinculación (primer formato) o Actualización (anual).
 * @property ProviderVersionStatus $status Borrador, En verificación, Cumplimiento, En aprobación, Aprobada o Rechazada.
 * @property PersonType $person_type
 * @property IdentityDocumentType $document_type
 * @property string $identification Número sin dígito de verificación.
 * @property string $name Nombre o razón social.
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address
 * @property int|null $department_id
 * @property int|null $municipality_id
 * @property int|null $country_id
 * @property int|null $economic_activity_id
 * @property string|null $economic_activity_description
 * @property CarbonImmutable|null $document_issued_on
 * @property int|null $nationality_country_id
 * @property CarbonImmutable|null $birth_date
 * @property int|null $birth_department_id
 * @property int|null $birth_municipality_id
 * @property string|null $education_level
 * @property ResidenceZone|null $residence_zone
 * @property list<string>|null $protection_groups Grupos de protección (natural; JSON): null sin respuesta, ['No aplica'] si no pertenece.
 * @property string|null $protection_group_other Texto libre cuando se elige "Otro".
 * @property string|null $occupation
 * @property string|null $occupation_other
 * @property string|null $employer_name
 * @property string|null $employer_activity
 * @property int|null $employer_economic_activity_id
 * @property string|null $minor_representative_name
 * @property string|null $minor_representative_identification
 * @property bool $has_foreign_accounts Posee cuentas en moneda extranjera (natural y jurídica).
 * @property int|null $foreign_account_country_id
 * @property string|null $foreign_account_bank
 * @property string|null $foreign_account_type
 * @property PepType|null $pep_type Tipo de PEP; solo natural y solo si se declara PEP.
 * @property string|null $other_activity_income Jurídica: ingresos derivados de otra actividad (pesos).
 * @property bool $accepts_electronic_means
 * @property string|null $tax_regime Texto de la característica provider_tax_regime.
 * @property string|null $company_type Texto de la característica provider_company_type.
 * @property string|null $legal_representative_name
 * @property IdentityDocumentType|null $legal_representative_document_type
 * @property string|null $legal_representative_identification
 * @property string|null $total_assets Jurídica: activos totales (pesos).
 * @property string|null $total_liabilities Jurídica: pasivos totales (pesos).
 * @property string|null $total_equity Jurídica: patrimonio (pesos).
 * @property bool $in_insolvency Jurídica: está en proceso de insolvencia o reorganización.
 * @property string|null $monthly_income Ingresos mensuales (pesos); obligatorio para enviar.
 * @property string|null $other_income Otros ingresos (jurídica: no operacionales) en pesos.
 * @property string|null $other_income_activity Concepto de los otros ingresos.
 * @property bool $foreign_currency_operations
 * @property string|null $foreign_currency_detail Detalle de las operaciones en moneda extranjera (solo si las hay).
 * @property bool $manages_public_resources Administra recursos públicos (lo hace PEP).
 * @property bool $declares_pep Se declara PEP (lo es hasta 2 años después del fin del cargo).
 * @property string|null $public_office Cargo público; se pide si administra recursos públicos o se declara PEP.
 * @property CarbonImmutable|null $pep_starts_on
 * @property CarbonImmutable|null $pep_ends_on Fin del cargo PEP; null = vigente.
 * @property bool $has_pep_relationship Tiene relación con un PEP (lo hace PEP).
 * @property string|null $pep_relation_name
 * @property string|null $pep_relation_identification
 * @property string|null $pep_relation_office
 * @property CarbonImmutable|null $pep_relation_starts_on
 * @property CarbonImmutable|null $pep_relation_ends_on
 * @property string|null $pep_relation_relationship
 * @property bool $is_pep Calculado por SaveProviderVersion::evaluatePep(); nunca se captura.
 * @property RiskLevel $risk_level Calculado: PEP → Alto; si no, natural Medio y jurídica Bajo.
 * @property string|null $dispatch_schedule "Despacho de pedidos": texto libre con las condiciones de despacho.
 * @property bool $accepts_truthfulness
 * @property bool $accepts_data_processing
 * @property bool $accepts_information_received
 * @property bool $accepts_funds_origin
 * @property int|null $submitted_by
 * @property CarbonImmutable|null $submitted_at
 * @property int|null $verified_by
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable|null $restrictive_lists_checked_on Fecha de consulta en listas restrictivas registrada al verificar (2026-12-10).
 * @property string|null $verification_observations
 * @property int|null $compliance_by
 * @property CarbonImmutable|null $compliance_at
 * @property string|null $compliance_observations
 * @property string|null $submitted_position
 * @property string|null $verified_position
 * @property string|null $compliance_position
 * @property int|null $management_by
 * @property string|null $management_position
 * @property bool|null $management_in_system Firma de Gerencia (PEP): true en el sistema, false física, null sin registrar.
 * @property CarbonImmutable|null $management_signed_on Fecha de la firma de Gerencia (la del papel en modo físico).
 * @property CarbonImmutable|null $management_registered_at Momento en que se registró en el sistema.
 * @property string|null $management_observations
 * @property int|null $rejected_by
 * @property CarbonImmutable|null $rejected_at
 * @property string|null $rejection_reason Se conserva al corregir el rechazo para ver qué corregir.
 * @property CarbonImmutable|null $approved_at Momento en que quedó aprobada y vigente.
 * @property CarbonImmutable $created_at Su año define la regla de una versión por año calendario.
 * @property-read Provider $provider
 */
final class ProviderVersion extends Model implements Signable
{
    /** @use HasFactory<ProviderVersionFactory> */
    use HasFactory;

    use SoftDeletes;
    use Userstamps;

    // Códigos de Characteristic de las listas del formulario (hoja "Criterios" del formato).
    public const OCCUPATION_CHARACTERISTIC_CODE = 'provider_occupation';

    public const EDUCATION_LEVEL_CHARACTERISTIC_CODE = 'provider_education_level';

    public const PROTECTION_GROUP_CHARACTERISTIC_CODE = 'provider_protection_group';

    /** Opción del grupo de protección que indica que no pertenece a ninguno: no se combina con otras. */
    public const PROTECTION_GROUP_NONE = 'No aplica';

    public const RELATIONSHIP_CHARACTERISTIC_CODE = 'provider_relationship';

    public const TAX_REGIME_CHARACTERISTIC_CODE = 'provider_tax_regime';

    /** Tipo de empresa (Pública, Privada, Mixta, Unión temporal...): lo administran los usuarios. */
    public const COMPANY_TYPE_CHARACTERISTIC_CODE = 'provider_company_type';

    /**
     * Campos del formulario que se capturan en pantalla (los de revisión los asigna el servidor).
     *
     * @var list<string>
     */
    public const FORM_FIELDS = [
        'person_type', 'document_type', 'identification', 'name', 'email', 'phone', 'address',
        'department_id', 'municipality_id', 'country_id', 'economic_activity_id', 'economic_activity_description',
        'document_issued_on', 'nationality_country_id', 'birth_date', 'birth_department_id', 'birth_municipality_id',
        'education_level', 'residence_zone', 'protection_groups', 'protection_group_other', 'occupation', 'occupation_other',
        'employer_name', 'employer_activity', 'employer_economic_activity_id', 'minor_representative_name',
        'minor_representative_identification', 'has_foreign_accounts', 'foreign_account_country_id', 'foreign_account_bank',
        'foreign_account_type', 'accepts_electronic_means', 'pep_type', 'other_activity_income',
        'tax_regime', 'company_type', 'legal_representative_name', 'legal_representative_document_type',
        'legal_representative_identification', 'total_assets', 'total_liabilities', 'total_equity', 'in_insolvency',
        'monthly_income', 'other_income', 'other_income_activity', 'foreign_currency_operations',
        'foreign_currency_detail', 'manages_public_resources', 'declares_pep', 'public_office', 'pep_starts_on',
        'pep_ends_on', 'has_pep_relationship', 'dispatch_schedule', 'accepts_truthfulness', 'accepts_data_processing',
        'accepts_information_received', 'accepts_funds_origin', ...self::PEP_RELATION_FIELDS,
    ];

    /**
     * "¿Tiene relación con PEP?": datos de la persona PEP con quien se relaciona una persona jurídica
     * (se limpian si la respuesta es No). En persona natural esa persona es una fila del grupo
     * familiar (pepRelatives con is_pep), como en el formato FO-300-01 V10.
     *
     * @var list<string>
     */
    public const PEP_RELATION_FIELDS = [
        'pep_relation_name', 'pep_relation_identification', 'pep_relation_office',
        'pep_relation_starts_on', 'pep_relation_ends_on', 'pep_relation_relationship',
    ];

    /**
     * Campos exclusivos de persona natural (se limpian en una persona jurídica).
     *
     * @var list<string>
     */
    public const NATURAL_FIELDS = [
        'document_issued_on', 'nationality_country_id', 'birth_date', 'birth_department_id', 'birth_municipality_id',
        'education_level', 'residence_zone', 'protection_groups', 'protection_group_other', 'occupation', 'occupation_other',
        'employer_name', 'employer_activity', 'employer_economic_activity_id', 'minor_representative_name',
        'minor_representative_identification', 'pep_type',
    ];

    /**
     * Campos exclusivos de persona jurídica (se limpian en una persona natural).
     *
     * @var list<string>
     */
    public const LEGAL_FIELDS = [
        'tax_regime', 'company_type', 'legal_representative_name', 'legal_representative_document_type',
        'legal_representative_identification', 'total_assets', 'total_liabilities', 'total_equity', 'in_insolvency',
        'other_activity_income', ...self::PEP_RELATION_FIELDS,
    ];

    /**
     * Cuenta en moneda extranjera: se piden con "¿Posee cuentas en moneda extranjera?" = Sí.
     *
     * @var list<string>
     */
    public const FOREIGN_ACCOUNT_FIELDS = ['foreign_account_country_id', 'foreign_account_bank', 'foreign_account_type'];

    /**
     * Cifras de la información financiera: cambian cada año, así que la actualización anual las deja
     * en blanco para que se diligencien con las del año nuevo (ProviderWorkflow::startUpdate).
     *
     * @var list<string>
     */
    public const FINANCIAL_FIELDS = [
        'monthly_income', 'other_income', 'other_income_activity', 'other_activity_income',
        'total_assets', 'total_liabilities', 'total_equity',
    ];

    /**
     * Cifras obligatorias para enviar a verificación: ingresos siempre; activos, pasivos y patrimonio en jurídica.
     * Devuelve true si alguna de ellas está vacía (null). Un valor 0 cuenta como diligenciado.
     */
    public function missingFinancialData(): bool
    {
        $required = $this->isNatural() ? ['monthly_income'] : ['monthly_income', 'total_assets', 'total_liabilities', 'total_equity'];

        return collect($required)->contains(fn (string $field): bool => $this->getAttribute($field) === null);
    }

    /**
     * Años tras el fin del cargo en que una persona deja de considerarse PEP (Decreto 830 de 2021).
     * Ej.: cargo terminado el 01/02/2025 → sigue siendo PEP hasta el 01/02/2027 (ver SaveProviderVersion::evaluatePep).
     */
    public const PEP_VALIDITY_YEARS = 2;

    /**
     * Declaraciones obligatorias para enviar la versión a verificación.
     *
     * @var list<string>
     */
    public const REQUIRED_DECLARATIONS = [
        'accepts_truthfulness', 'accepts_data_processing', 'accepts_information_received', 'accepts_funds_origin',
    ];

    protected $fillable = [
        ...self::FORM_FIELDS,
        'provider_id', 'number', 'request_type', 'status', 'is_pep', 'risk_level',
        'submitted_by', 'submitted_at', 'submitted_position', 'verified_by', 'verified_at', 'verified_position', 'verification_observations', 'restrictive_lists_checked_on',
        'compliance_by', 'compliance_at', 'compliance_position', 'compliance_observations',
        'rejected_by', 'rejected_at', 'rejection_reason', 'approved_at',
        'management_by', 'management_position', 'management_in_system', 'management_signed_on', 'management_registered_at', 'management_observations',
    ];

    /**
     * Campos de las firmas de revisión: se descartan al devolver o corregir la versión.
     * Cada llave es la columna y el valor (siempre null) el que queda; también se excluyen al copiar
     * la versión en una actualización. No incluye rechazo ni aprobación por proceso (approvals).
     */
    public const REVIEW_RESET = [
        'submitted_by' => null, 'submitted_at' => null, 'submitted_position' => null,
        'verified_by' => null, 'verified_at' => null, 'verified_position' => null, 'verification_observations' => null,
        'restrictive_lists_checked_on' => null,
        'compliance_by' => null, 'compliance_at' => null, 'compliance_position' => null, 'compliance_observations' => null,
        'management_by' => null, 'management_position' => null, 'management_in_system' => null, 'management_signed_on' => null,
        'management_registered_at' => null, 'management_observations' => null,
    ];

    protected function casts(): array
    {
        return [
            'request_type' => ProviderRequestType::class,
            'status' => ProviderVersionStatus::class,
            'person_type' => PersonType::class,
            'document_type' => IdentityDocumentType::class,
            'legal_representative_document_type' => IdentityDocumentType::class,
            'residence_zone' => ResidenceZone::class,
            'pep_type' => PepType::class,
            'protection_groups' => 'array',
            'risk_level' => RiskLevel::class,
            'document_issued_on' => 'date',
            'birth_date' => 'date',
            'pep_starts_on' => 'date',
            'pep_ends_on' => 'date',
            'pep_relation_starts_on' => 'date',
            'pep_relation_ends_on' => 'date',
            'total_assets' => 'decimal:2',
            'total_liabilities' => 'decimal:2',
            'total_equity' => 'decimal:2',
            'monthly_income' => 'decimal:2',
            'other_income' => 'decimal:2',
            'other_activity_income' => 'decimal:2',
            'has_foreign_accounts' => 'boolean',
            'accepts_electronic_means' => 'boolean',
            'in_insolvency' => 'boolean',
            'foreign_currency_operations' => 'boolean',
            'manages_public_resources' => 'boolean',
            'declares_pep' => 'boolean',
            'has_pep_relationship' => 'boolean',
            'is_pep' => 'boolean',
            'accepts_truthfulness' => 'boolean',
            'accepts_data_processing' => 'boolean',
            'accepts_information_received' => 'boolean',
            'accepts_funds_origin' => 'boolean',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'restrictive_lists_checked_on' => 'date',
            'compliance_at' => 'datetime',
            'rejected_at' => 'datetime',
            'approved_at' => 'datetime',
            'management_in_system' => 'boolean',
            'management_signed_on' => 'date',
            'management_registered_at' => 'datetime',
        ];
    }

    /**
     * Proveedor (tercero) al que pertenece la versión.
     *
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Contactos por rol fijo del formato (máximo uno por rol).
     *
     * @return HasMany<ProviderVersionContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(ProviderVersionContact::class);
    }

    /**
     * Accionistas con 5 % o más (solo persona jurídica).
     *
     * @return HasMany<ProviderVersionShareholder, $this>
     */
    public function shareholders(): HasMany
    {
        return $this->hasMany(ProviderVersionShareholder::class);
    }

    /**
     * Grupo básico familiar PEP.
     *
     * @return HasMany<ProviderVersionPepRelative, $this>
     */
    public function pepRelatives(): HasMany
    {
        return $this->hasMany(ProviderVersionPepRelative::class);
    }

    /**
     * Anexos (archivos) del formato.
     *
     * @return HasMany<ProviderVersionDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ProviderVersionDocument::class);
    }

    /**
     * Aprobaciones de los directores, una por proceso vinculado.
     *
     * @return HasMany<ProviderVersionApproval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(ProviderVersionApproval::class);
    }

    // Ubicaciones y actividades: incluyen eliminadas para que la foto histórica siga mostrando el dato.

    /** @return BelongsTo<GeographicLocation, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class)->withTrashed();
    }

    /** @return BelongsTo<GeographicLocation, $this> */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class)->withTrashed();
    }

    /** @return BelongsTo<GeographicLocation, $this> */
    public function country(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class)->withTrashed();
    }

    /** @return BelongsTo<GeographicLocation, $this> */
    public function foreignAccountCountry(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class, 'foreign_account_country_id')->withTrashed();
    }

    /** @return BelongsTo<GeographicLocation, $this> */
    public function nationality(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class, 'nationality_country_id')->withTrashed();
    }

    /** @return BelongsTo<GeographicLocation, $this> */
    public function birthDepartment(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class, 'birth_department_id')->withTrashed();
    }

    /** @return BelongsTo<GeographicLocation, $this> */
    public function birthMunicipality(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class, 'birth_municipality_id')->withTrashed();
    }

    /** @return BelongsTo<EconomicActivity, $this> */
    public function economicActivity(): BelongsTo
    {
        return $this->belongsTo(EconomicActivity::class);
    }

    /** @return BelongsTo<EconomicActivity, $this> */
    public function employerEconomicActivity(): BelongsTo
    {
        return $this->belongsTo(EconomicActivity::class, 'employer_economic_activity_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return BelongsTo<User, $this> */
    public function complianceOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'compliance_by');
    }

    /**
     * Quien aprobó como Gerencia o registró su firma física.
     *
     * @return BelongsTo<User, $this>
     */
    public function managementSigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'management_by');
    }

    /** Tiene registrada la aprobación de Gerencia (en físico o en el sistema): management_in_system no es null. */
    public function hasManagementApproval(): bool
    {
        return $this->management_in_system !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    /** Está en Borrador: único estado en que se editan datos y líneas. */
    public function isDraft(): bool
    {
        return $this->status === ProviderVersionStatus::Draft;
    }

    /** Es persona natural (formato FO-300-01); si no, jurídica (FO-300-37). */
    public function isNatural(): bool
    {
        return $this->person_type === PersonType::Natural;
    }

    /**
     * Pertenece a algún grupo de protección especial: null sin respuesta, false con "No aplica".
     * True con cualquier otra selección de la característica provider_protection_group.
     */
    public function belongsToProtectionGroup(): ?bool
    {
        if ($this->protection_groups === null || $this->protection_groups === []) {
            return null;
        }

        return $this->protection_groups !== [self::PROTECTION_GROUP_NONE];
    }

    /** Grupos de protección elegidos (sin "No aplica"), separados por coma. */
    public function protectionGroupsLabel(): string
    {
        return collect($this->protection_groups ?? [])->reject(fn (string $group): bool => $group === self::PROTECTION_GROUP_NONE)->join(', ');
    }

    /** Tiene cargo público registrado: administra recursos públicos, se declara PEP o ambas. */
    public function hasPublicOffice(): bool
    {
        return $this->manages_public_resources || $this->declares_pep;
    }

    /**
     * Enlaces enviados al proveedor para diligenciar y firmar esta versión (actualización anual, 2026-12-11).
     *
     * @return HasMany<ProviderFormInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(ProviderFormInvitation::class, 'provider_version_id');
    }

    /**
     * Último enlace enviado (el que muestra el detalle del proveedor).
     *
     * @return HasOne<ProviderFormInvitation, $this>
     */
    public function latestInvitation(): HasOne
    {
        return $this->hasOne(ProviderFormInvitation::class, 'provider_version_id')->latestOfMany();
    }

    /**
     * Firmas electrónicas de la versión (proveedor, envío, verificación, cumplimiento, aprobaciones y Gerencia).
     *
     * @return MorphMany<ElectronicSignature, $this>
     */
    public function signatures(): MorphMany
    {
        return $this->morphMany(ElectronicSignature::class, 'signable');
    }

    /**
     * Firma vigente de un paso (usa la relación signatures si ya está cargada; si no, la carga).
     * Si hubiera varias sin anular, devuelve la más reciente; null si el paso no está firmado.
     */
    public function signatureFor(SignatureStep $step): ?ElectronicSignature
    {
        return $this->signatures
            ->filter(fn (ElectronicSignature $signature): bool => $signature->step === $step && ! $signature->isVoided())
            ->sortByDesc('signed_at')
            ->first();
    }

    /**
     * Contenido del formato que respaldan las firmas: los campos del formulario y sus líneas
     * (contactos, accionistas, grupo familiar PEP y anexos). No incluye estado ni firmas.
     *
     * Normalización para que la huella sea estable: enums → su valor, fechas → 'Y-m-d', booleanos,
     * arreglos y null se dejan igual, todo lo demás → texto (ej. decimal 1500000.00 → "1500000.00").
     * Las filas de cada línea se ordenan por su JSON para que el orden de inserción no cambie la huella.
     *
     * @return array<string, mixed>
     */
    public function signatureContent(): array
    {
        $this->loadMissing(['contacts', 'shareholders', 'pepRelatives', 'documents']);

        $normalize = fn (mixed $value): mixed => match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value), is_array($value), $value === null => $value,
            default => (string) $value,
        };
        $rows = fn ($items, array $fields): array => $items
            ->map(fn (Model $item): array => array_map($normalize, $item->only($fields)))
            ->sortBy(fn (array $row): string => (string) json_encode($row))
            ->values()->all();

        return [
            'provider_id' => $this->provider_id,
            'number' => $this->number,
            'fields' => array_map($normalize, $this->only(self::FORM_FIELDS)),
            'contacts' => $rows($this->contacts, ['role', 'name', 'job_title', 'phone', 'email']),
            'shareholders' => $rows($this->shareholders, ['document_type', 'identification', 'name', 'legal_representative_name', 'legal_representative_identification', 'ownership_percentage']),
            'pep_relatives' => $rows($this->pepRelatives, ['document_type', 'identification', 'name', 'relationship', 'is_pep', 'public_office', 'pep_ends_on']),
            'documents' => $rows($this->documents, ['type', 'path', 'original_name', 'issued_on']),
        ];
    }

    /** Descripción para la consulta de firmas. Ej.: "FO-300-37 · ACME SAS · versión 2". */
    public function signatureDescription(): string
    {
        return "{$this->person_type->form()['code']} · {$this->name} · versión {$this->number}";
    }

    /** Nombre del archivo PDF del formato de esta versión. Ej.: "FO-300-01-1234567-v3.pdf". */
    public function pdfFileName(): string
    {
        return "{$this->person_type->form()['code']}-{$this->identification}-v{$this->number}.pdf";
    }
}
