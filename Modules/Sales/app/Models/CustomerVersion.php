<?php

declare(strict_types=1);

namespace Modules\Sales\App\Models;

use App\Enums\IdentityDocumentType;
use App\Enums\PersonType;
use App\Enums\ResidenceZone;
use App\Enums\RiskLevel;
use App\Models\EconomicActivity;
use App\Models\GeographicLocation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Sales\App\Enums\CustomerRequestType;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\Database\Factories\CustomerVersionFactory;

/**
 * Versión del formato de clientes: FO-300-14 v15 (persona natural) o FO-300-36 v5 (persona jurídica), ambos
 * emitidos el 02/03/2026. Foto completa del formulario de una vinculación o actualización de datos.
 *
 * Solo se edita en Borrador. Sus líneas (contactos, accionistas, familiares PEP y anexos) son tablas hijas sin
 * SoftDeletes ni Userstamps (excepción a la regla 5, como en proveedores). Escritura por SaveCustomerVersion
 * (datos, PEP y riesgo) y ManageCustomerVersionLines (líneas).
 *
 * Montos: decimales en pesos con 2 decimales (cast decimal:2, se leen como texto).
 *
 * @property int $id
 * @property int $customer_id
 * @property int $number Consecutivo de versión del cliente (1, 2, 3…).
 * @property CustomerRequestType $request_type
 * @property CustomerVersionStatus $status
 * @property PersonType $person_type
 * @property IdentityDocumentType $document_type
 * @property string $identification
 * @property string $name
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
 * @property list<string>|null $protection_groups
 * @property string|null $protection_group_other
 * @property string|null $occupation
 * @property string|null $occupation_other
 * @property string|null $employer_name
 * @property string|null $independent_activity
 * @property string|null $minor_representative_name
 * @property string|null $minor_representative_identification
 * @property string|null $tax_regime
 * @property string|null $company_type
 * @property string|null $legal_representative_name
 * @property IdentityDocumentType|null $legal_representative_document_type
 * @property string|null $legal_representative_identification
 * @property string|null $total_assets
 * @property string|null $total_liabilities
 * @property string|null $total_equity
 * @property string|null $monthly_income
 * @property string|null $other_income
 * @property string|null $other_income_activity
 * @property bool $in_insolvency
 * @property bool $foreign_currency_operations
 * @property string|null $foreign_currency_detail
 * @property bool $has_foreign_accounts
 * @property int|null $foreign_account_country_id
 * @property string|null $foreign_account_bank
 * @property string|null $foreign_account_type
 * @property bool $manages_public_resources
 * @property bool $declares_pep
 * @property string|null $public_office
 * @property CarbonImmutable|null $pep_starts_on
 * @property CarbonImmutable|null $pep_ends_on
 * @property bool $has_pep_relationship
 * @property bool $is_pep Calculado por SaveCustomerVersion; nunca se captura.
 * @property RiskLevel $risk_level Calculado: PEP → Alto; si no, natural Medio y jurídica Bajo.
 * @property string|null $orders_reception_schedule
 * @property bool $accepts_truthfulness
 * @property bool $accepts_data_processing
 * @property bool $accepts_information_received
 * @property bool $accepts_funds_origin
 * @property bool $accepts_value_transfer
 * @property bool $accepts_credit_bureau
 * @property CarbonImmutable $created_at
 * @property-read Customer $customer
 * @property-read Collection<int, CustomerContact> $contacts
 * @property-read Collection<int, CustomerShareholder> $shareholders
 * @property-read Collection<int, CustomerPepRelative> $pepRelatives
 * @property-read Collection<int, CustomerDocument> $documents
 */
final class CustomerVersion extends Model
{
    /** @use HasFactory<CustomerVersionFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    protected $table = 'sales_customer_versions';

    // Listas del formulario: las mismas características generales del formato de proveedores (hoja "Criterios"
    // idéntica en ocupación, nivel de educación, grupo de protección, parentesco, régimen y tipo de empresa).
    public const OCCUPATION_CHARACTERISTIC_CODE = 'provider_occupation';

    public const EDUCATION_LEVEL_CHARACTERISTIC_CODE = 'provider_education_level';

    public const PROTECTION_GROUP_CHARACTERISTIC_CODE = 'provider_protection_group';

    /** Opción del grupo de protección que indica que no pertenece a ninguno: no se combina con otras. */
    public const PROTECTION_GROUP_NONE = 'No aplica';

    public const RELATIONSHIP_CHARACTERISTIC_CODE = 'provider_relationship';

    public const TAX_REGIME_CHARACTERISTIC_CODE = 'provider_tax_regime';

    public const COMPANY_TYPE_CHARACTERISTIC_CODE = 'provider_company_type';

    /**
     * Años tras el fin del cargo en que una persona deja de considerarse PEP (Decreto 830 de 2021, nota del formato).
     * Ej.: cargo terminado el 01/02/2025 → sigue siendo PEP hasta el 01/02/2027.
     */
    public const PEP_VALIDITY_YEARS = 2;

    /**
     * Campos del formulario que se capturan en pantalla.
     *
     * @var list<string>
     */
    public const FORM_FIELDS = [
        'person_type', 'document_type', 'identification', 'name', 'email', 'phone', 'address',
        'department_id', 'municipality_id', 'country_id', 'economic_activity_id',
        'document_issued_on', 'nationality_country_id', 'birth_date', 'birth_department_id', 'birth_municipality_id',
        'education_level', 'residence_zone', 'protection_groups', 'protection_group_other', 'occupation', 'occupation_other',
        'employer_name', 'independent_activity', 'minor_representative_name', 'minor_representative_identification',
        'tax_regime', 'company_type', 'legal_representative_name', 'legal_representative_document_type',
        'legal_representative_identification', 'total_assets', 'total_liabilities', 'total_equity',
        'monthly_income', 'other_income', 'other_income_activity', 'in_insolvency', 'foreign_currency_operations',
        'foreign_currency_detail', 'has_foreign_accounts', 'foreign_account_country_id', 'foreign_account_bank', 'foreign_account_type',
        'manages_public_resources', 'declares_pep', 'public_office', 'pep_starts_on', 'pep_ends_on', 'has_pep_relationship',
        'orders_reception_schedule', 'accepts_truthfulness', 'accepts_data_processing', 'accepts_information_received',
        'accepts_funds_origin', 'accepts_value_transfer', 'accepts_credit_bureau',
    ];

    /**
     * Campos exclusivos de persona natural (se limpian en una persona jurídica).
     *
     * @var list<string>
     */
    public const NATURAL_FIELDS = [
        'document_issued_on', 'nationality_country_id', 'birth_date', 'birth_department_id', 'birth_municipality_id',
        'education_level', 'residence_zone', 'protection_groups', 'protection_group_other', 'occupation', 'occupation_other',
        'employer_name', 'independent_activity', 'minor_representative_name', 'minor_representative_identification',
        'other_income_activity',
    ];

    /**
     * Campos exclusivos de persona jurídica (se limpian en una persona natural).
     *
     * @var list<string>
     */
    public const LEGAL_FIELDS = [
        'tax_regime', 'company_type', 'legal_representative_name', 'legal_representative_document_type',
        'legal_representative_identification', 'total_assets', 'total_liabilities', 'total_equity', 'accepts_credit_bureau',
    ];

    /**
     * Cuenta en moneda extranjera: se piden con "¿Posee cuentas en moneda extranjera?" = Sí.
     *
     * @var list<string>
     */
    public const FOREIGN_ACCOUNT_FIELDS = ['foreign_account_country_id', 'foreign_account_bank', 'foreign_account_type'];

    /**
     * Cifras de la información financiera: cambian cada año (la actualización las deja en blanco, fase 2).
     *
     * @var list<string>
     */
    public const FINANCIAL_FIELDS = ['monthly_income', 'other_income', 'other_income_activity', 'total_assets', 'total_liabilities', 'total_equity'];

    /**
     * Declaraciones obligatorias para enviar o firmar el formato. La autorización del RTVSS y la de centrales
     * de riesgo (solo jurídica) son autorizaciones opcionales.
     *
     * @var list<string>
     */
    public const REQUIRED_DECLARATIONS = ['accepts_truthfulness', 'accepts_data_processing', 'accepts_information_received', 'accepts_funds_origin'];

    protected $fillable = [
        ...self::FORM_FIELDS,
        'customer_id', 'number', 'request_type', 'status', 'economic_activity_description', 'is_pep', 'risk_level',
    ];

    protected static function newFactory(): CustomerVersionFactory
    {
        return CustomerVersionFactory::new();
    }

    protected function casts(): array
    {
        return [
            'request_type' => CustomerRequestType::class,
            'status' => CustomerVersionStatus::class,
            'person_type' => PersonType::class,
            'document_type' => IdentityDocumentType::class,
            'legal_representative_document_type' => IdentityDocumentType::class,
            'residence_zone' => ResidenceZone::class,
            'protection_groups' => 'array',
            'risk_level' => RiskLevel::class,
            'document_issued_on' => 'date',
            'birth_date' => 'date',
            'pep_starts_on' => 'date',
            'pep_ends_on' => 'date',
            'total_assets' => 'decimal:2',
            'total_liabilities' => 'decimal:2',
            'total_equity' => 'decimal:2',
            'monthly_income' => 'decimal:2',
            'other_income' => 'decimal:2',
            'in_insolvency' => 'boolean',
            'foreign_currency_operations' => 'boolean',
            'has_foreign_accounts' => 'boolean',
            'manages_public_resources' => 'boolean',
            'declares_pep' => 'boolean',
            'has_pep_relationship' => 'boolean',
            'is_pep' => 'boolean',
            'accepts_truthfulness' => 'boolean',
            'accepts_data_processing' => 'boolean',
            'accepts_information_received' => 'boolean',
            'accepts_funds_origin' => 'boolean',
            'accepts_value_transfer' => 'boolean',
            'accepts_credit_bureau' => 'boolean',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<CustomerContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class);
    }

    /** @return HasMany<CustomerShareholder, $this> */
    public function shareholders(): HasMany
    {
        return $this->hasMany(CustomerShareholder::class);
    }

    /** @return HasMany<CustomerPepRelative, $this> */
    public function pepRelatives(): HasMany
    {
        return $this->hasMany(CustomerPepRelative::class);
    }

    /** @return HasMany<CustomerDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(CustomerDocument::class);
    }

    // Ubicaciones: incluyen eliminadas para que la foto histórica siga mostrando el dato.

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

    /** @return BelongsTo<GeographicLocation, $this> */
    public function foreignAccountCountry(): BelongsTo
    {
        return $this->belongsTo(GeographicLocation::class, 'foreign_account_country_id')->withTrashed();
    }

    /** @return BelongsTo<EconomicActivity, $this> */
    public function economicActivity(): BelongsTo
    {
        return $this->belongsTo(EconomicActivity::class);
    }

    /** Único estado editable. */
    public function isDraft(): bool
    {
        return $this->status === CustomerVersionStatus::Draft;
    }

    public function isNatural(): bool
    {
        return $this->person_type === PersonType::Natural;
    }

    /**
     * Código, versión, fecha de emisión y título del formato físico según el tipo de persona (fijos: una versión
     * nueva del formato se actualiza aquí).
     *
     * @return array{code: string, version: int, issued_on: string, title: string}
     */
    public static function form(PersonType $type): array
    {
        return match ($type) {
            PersonType::Natural => ['code' => 'FO-300-14', 'version' => 15, 'issued_on' => '02/03/2026', 'title' => 'VINCULACIÓN Y ACTUALIZACIÓN PERSONA NATURAL'],
            PersonType::Legal => ['code' => 'FO-300-36', 'version' => 5, 'issued_on' => '02/03/2026', 'title' => 'VINCULACIÓN / ACTUALIZACIÓN DATOS PERSONA JURÍDICA'],
        };
    }

    /** Grupos de protección sin "No aplica", para el detalle. */
    public function protectionGroupsLabel(): string
    {
        return collect($this->protection_groups ?? [])->reject(fn (string $group): bool => $group === self::PROTECTION_GROUP_NONE)->join(', ');
    }

    /**
     * Declaraciones obligatorias sin aceptar (para avisar antes de enviar o firmar).
     *
     * @return list<string>
     */
    public function missingDeclarations(): array
    {
        return array_values(array_filter(self::REQUIRED_DECLARATIONS, fn (string $field): bool => ! $this->getAttribute($field)));
    }
}
