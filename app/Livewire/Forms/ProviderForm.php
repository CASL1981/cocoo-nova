<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Enums\GeographicLevel;
use App\Enums\IdentityDocumentType;
use App\Enums\PepType;
use App\Enums\PersonType;
use App\Enums\ProviderContactRole;
use App\Enums\ResidenceZone;
use App\Livewire\Concerns\SanitizesPayload;
use App\Models\CharacteristicOption;
use App\Models\EconomicActivity;
use App\Models\GeographicLocation;
use App\Models\Provider;
use App\Models\ProviderVersion;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Livewire\Form;

/**
 * Formulario de una versión del formato de vinculación: FO-300-01 V10 (persona natural) o
 * FO-300-37 V11 (persona jurídica).
 *
 * Los campos obligatorios dependen del tipo de persona y de las respuestas (ocupación
 * "Otro", PEP, moneda extranjera, cuentas en el exterior, menor de edad). Las declaraciones se exigen al enviar
 * a verificación (ProviderWorkflow::submit), no al guardar el Borrador.
 *
 * Patrón de las reglas: $requiredNatural / $requiredLegal valen 'required' para el tipo de persona
 * que usa el campo y 'nullable' para el otro; los campos del tipo que no aplica los limpia
 * SaveProviderVersion. La escritura (cálculo de PEP y riesgo) también vive en SaveProviderVersion.
 */
final class ProviderForm extends Form
{
    use SanitizesPayload;

    /** Valor de las listas de Características que obliga a especificar "¿Cuál?". */
    public const OTHER_OPTION = 'Otro';

    // Versión en edición; null al registrar un proveedor nuevo.
    public ?ProviderVersion $version = null;

    // Proveedor aprobado o ya en uso: su identificación y tipo de persona no se editan.
    public bool $identityLocked = false;

    // Por defecto persona jurídica con NIT; al cambiar a natural el modal ajusta el documento.
    public string $person_type = 'legal';

    public string $document_type = 'NIT';

    public string $identification = '';

    public string $name = '';

    public ?string $email = null;

    public ?string $phone = null;

    public ?string $address = null;

    // Ids de geographic_locations como texto (valor del select); se validan como enteros.
    public ?string $department_id = null;

    public ?string $municipality_id = null;

    // País de residencia (natural) o de constitución (jurídica).
    public ?string $country_id = null;

    public ?string $economic_activity_id = null;

    public ?string $economic_activity_description = null;

    // Persona natural.
    public ?string $document_issued_on = null;

    public ?string $nationality_country_id = null;

    public ?string $birth_date = null;

    public ?string $birth_department_id = null;

    public ?string $birth_municipality_id = null;

    public ?string $education_level = null;

    public ?string $residence_zone = null;

    /** @var list<string> Grupos de protección especial (selección múltiple). */
    public array $protection_groups = [];

    public ?string $protection_group_other = null;

    public ?string $occupation = null;

    public ?string $occupation_other = null;

    public ?string $employer_name = null;

    public ?string $employer_activity = null;

    public ?string $employer_economic_activity_id = null;

    public ?string $minor_representative_name = null;

    public ?string $minor_representative_identification = null;

    // Autorización de consulta en centrales de riesgo (declaración solo del formato natural).
    public bool $accepts_risk_bureau = false;

    // Valor de PepType; solo natural y solo si declara PEP.
    public ?string $pep_type = null;

    // Persona jurídica.
    public ?string $tax_regime = null;

    public ?string $company_type = null;

    public ?string $legal_representative_name = null;

    public ?string $legal_representative_document_type = null;

    public ?string $legal_representative_identification = null;

    // Cifras en pesos enteros sin formato (las envía <x-forms.money>). No se copian al iniciar
    // una actualización anual (ProviderVersion::FINANCIAL_FIELDS) y submit las exige.
    public ?string $total_assets = null;

    public ?string $total_liabilities = null;

    // Puede ser negativo (patrimonio negativo); no se calcula como activos − pasivos, se digita.
    public ?string $total_equity = null;

    public bool $in_insolvency = false;

    // Jurídica: ingresos derivados de otra actividad (distinto de other_income).
    public ?string $other_activity_income = null;

    // Información financiera y moneda extranjera.
    public ?string $monthly_income = null;

    // Natural: otros ingresos; jurídica: otros ingresos no operacionales.
    public ?string $other_income = null;

    // Actividad (natural) o concepto (jurídica) de other_income; obligatorio si other_income > 0.
    public ?string $other_income_activity = null;

    public bool $foreign_currency_operations = false;

    public ?string $foreign_currency_detail = null;

    public bool $has_foreign_accounts = false;

    // Cuenta en moneda extranjera (solo si has_foreign_accounts).
    public ?string $foreign_account_country_id = null;

    public ?string $foreign_account_bank = null;

    public ?string $foreign_account_type = null;

    // PEP. Si declara PEP, SaveProviderVersion marca is_pep y el riesgo queda Alto (PersonType::riskLevel).
    public bool $manages_public_resources = false;

    public bool $declares_pep = false;

    public ?string $public_office = null;

    public ?string $pep_starts_on = null;

    public ?string $pep_ends_on = null;

    public bool $has_pep_relationship = false;

    // Persona PEP con quien tiene relación (jurídica, solo si has_pep_relationship). En natural se
    // registra como fila del grupo familiar marcada como PEP (detalle del proveedor).
    public ?string $pep_relation_name = null;

    public ?string $pep_relation_identification = null;

    public ?string $pep_relation_office = null;

    public ?string $pep_relation_starts_on = null;

    public ?string $pep_relation_ends_on = null;

    public ?string $pep_relation_relationship = null;

    // Contactos y declaraciones. Contactos indexados por el valor de ProviderContactRole (ver emptyContacts()).
    /** @var array<string, array{name: ?string, job_title: ?string, phone: ?string, email: ?string}> */
    public array $contacts = [];

    public ?string $dispatch_schedule = null;

    // Declaraciones: falsas por defecto; guardar el Borrador no las exige, enviar sí.
    public bool $accepts_truthfulness = false;

    public bool $accepts_data_processing = false;

    public bool $accepts_information_received = false;

    public bool $accepts_funds_origin = false;

    public bool $accepts_electronic_means = false;

    /**
     * Carga una versión para editar. Recorre ProviderVersion::FORM_FIELDS y adapta cada valor al
     * tipo del campo: booleanos y arreglos tal cual, enums por su valor, fechas como Y-m-d,
     * números como texto; un nulo toma el valor neutro del campo (false, [] o null).
     * Los contactos parten de emptyContacts() y se llenan con los guardados, por rol.
     */
    public function setVersion(ProviderVersion $version): void
    {
        $this->version = $version;
        $this->identityLocked = $version->provider->isIdentityLocked();

        // Los valores se llevan al formato de los campos: enums y números como texto, fechas Y-m-d.
        $values = [];
        foreach (ProviderVersion::FORM_FIELDS as $field) {
            $value = $version->getAttribute($field);

            $values[$field] = match (true) {
                is_bool($value), is_array($value) => $value,
                $value instanceof \BackedEnum => (string) $value->value,
                $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
                $value === null => match (true) {
                    is_bool($this->{$field}) => false,
                    is_array($this->{$field}) => [],
                    default => null,
                },
                default => (string) $value,
            };
        }
        $this->fill($values);

        $this->contacts = self::emptyContacts();
        foreach ($version->contacts as $contact) {
            $this->contacts[$contact->role->value] = $contact->only(['name', 'job_title', 'phone', 'email']);
        }
    }

    /** Tipo de persona elegido; un valor inválido se trata como jurídica. */
    public function personType(): PersonType
    {
        return PersonType::tryFrom($this->person_type) ?? PersonType::Legal;
    }

    /** El formulario es el de persona natural (FO-300-01 V10). */
    public function isNatural(): bool
    {
        return $this->personType() === PersonType::Natural;
    }

    /**
     * El cargo público y sus fechas se piden si administra recursos públicos, si se declara PEP o ambas.
     */
    public function requiresPublicOffice(): bool
    {
        return $this->manages_public_resources || $this->declares_pep;
    }

    /** Persona jurídica que tiene relación con un PEP: pide los datos de esa persona en el formulario. */
    public function requiresPepRelation(): bool
    {
        return ! $this->isNatural() && $this->has_pep_relationship;
    }

    /** Documento que exige nacionalidad (cédula de extranjería o pasaporte). */
    public function requiresNationality(): bool
    {
        return in_array($this->document_type, [IdentityDocumentType::ForeignerId->value, IdentityDocumentType::Passport->value], true);
    }

    /** Documento de menor de edad (RC o TI): exige representante legal o apoderado. */
    public function isMinor(): bool
    {
        return in_array($this->document_type, [IdentityDocumentType::CivilRegistry->value, IdentityDocumentType::IdentityCard->value], true);
    }

    /**
     * Reglas condicionales principales:
     * - Natural: expedición, nacimiento, educación, zona, grupos de protección y ocupación son
     *   obligatorios; nacionalidad solo con CE o pasaporte; representante del menor con RC o TI.
     * - Jurídica: régimen, tipo de empresa, representante legal y activos/pasivos/patrimonio.
     * - Ambos: ingresos mensuales; concepto de otros ingresos si son > 0; detalle de moneda
     *   extranjera y datos de la cuenta si responde Sí; cargo público e inicio si administra
     *   recursos públicos o declara PEP; datos del PEP relacionado solo en jurídica.
     * - Listas de Características: solo opciones activas; CIIU activos más el ya guardado.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        $natural = $this->isNatural();
        $requiredNatural = $natural ? 'required' : 'nullable';
        $requiredLegal = $natural ? 'nullable' : 'required';

        return [
            'person_type' => ['required', Rule::enum(PersonType::class)],
            'document_type' => ['required', Rule::in(array_map(fn (IdentityDocumentType $type) => $type->value, $this->personType()->documentTypes()))],
            // Letras y números sin puntos, guiones ni DV, para todo tipo de documento (la regla no
            // distingue NIT de pasaporte o CE). Único entre proveedores, incluidos eliminados.
            'identification' => [
                'required', 'string', 'max:20', 'regex:/^[0-9A-Za-z]+$/',
                Rule::unique(Provider::class, 'identification')->ignore($this->version?->provider_id),
            ],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:150'],
            'phone' => ['required', 'string', 'max:50'],
            'address' => ['required', 'string', 'max:255'],
            'department_id' => ['required', 'integer', GeographicLocation::existsRule(GeographicLevel::Department)],
            'municipality_id' => ['required', 'integer', $this->municipalityOf($this->department_id)],
            'country_id' => ['required', 'integer', GeographicLocation::existsRule(GeographicLevel::Country)],
            // Solo CIIU activos, más el ya guardado en esta versión aunque se haya inactivado.
            'economic_activity_id' => ['required', 'integer', EconomicActivity::selectableRule($this->version?->economic_activity_id)],
            'economic_activity_description' => ['nullable', 'string', 'max:255'],

            'document_issued_on' => [$requiredNatural, 'nullable', 'date', 'before_or_equal:today'],
            'nationality_country_id' => [$natural && $this->requiresNationality() ? 'required' : 'nullable', 'integer', GeographicLocation::existsRule(GeographicLevel::Country)],
            'birth_date' => [$requiredNatural, 'nullable', 'date', 'before:today'],
            'birth_department_id' => ['nullable', 'integer', GeographicLocation::existsRule(GeographicLevel::Department)],
            'birth_municipality_id' => ['nullable', 'integer', $this->municipalityOf($this->birth_department_id)],
            'education_level' => [$requiredNatural, 'nullable', Rule::in($this->options(ProviderVersion::EDUCATION_LEVEL_CHARACTERISTIC_CODE))],
            'residence_zone' => [$requiredNatural, 'nullable', Rule::enum(ResidenceZone::class)],
            // Selección múltiple; "No aplica" no se combina con otros grupos.
            'protection_groups' => [$natural ? 'required' : 'nullable', 'array', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_array($value) && in_array(ProviderVersion::PROTECTION_GROUP_NONE, $value, true) && count($value) > 1) {
                    $fail('"'.ProviderVersion::PROTECTION_GROUP_NONE.'" no se combina con otros grupos de protección.');
                }
            }],
            'protection_groups.*' => ['distinct', Rule::in($this->options(ProviderVersion::PROTECTION_GROUP_CHARACTERISTIC_CODE))],
            'protection_group_other' => [$natural && in_array(self::OTHER_OPTION, $this->protection_groups, true) ? 'required' : 'nullable', 'string', 'max:150'],
            'occupation' => [$requiredNatural, 'nullable', Rule::in($this->options(ProviderVersion::OCCUPATION_CHARACTERISTIC_CODE))],
            'occupation_other' => [$natural && $this->occupation === self::OTHER_OPTION ? 'required' : 'nullable', 'string', 'max:150'],
            'employer_name' => ['nullable', 'string', 'max:255'],
            'employer_activity' => ['nullable', 'string', 'max:255'],
            'employer_economic_activity_id' => ['nullable', 'integer', EconomicActivity::selectableRule($this->version?->employer_economic_activity_id)],
            'minor_representative_name' => [$natural && $this->isMinor() ? 'required' : 'nullable', 'string', 'max:255'],
            'minor_representative_identification' => [$natural && $this->isMinor() ? 'required' : 'nullable', 'string', 'max:20'],
            'accepts_risk_bureau' => ['boolean'],
            // Tipo de PEP: solo el formato natural lo pide, cuando se declara PEP.
            'pep_type' => [$natural && $this->declares_pep ? 'required' : 'nullable', Rule::enum(PepType::class)],

            'tax_regime' => [$requiredLegal, 'nullable', Rule::in($this->options(ProviderVersion::TAX_REGIME_CHARACTERISTIC_CODE))],
            'company_type' => [$requiredLegal, 'nullable', Rule::in($this->options(ProviderVersion::COMPANY_TYPE_CHARACTERISTIC_CODE))],
            'legal_representative_name' => [$requiredLegal, 'nullable', 'string', 'max:255'],
            'legal_representative_document_type' => [$requiredLegal, 'nullable', Rule::in(array_map(fn (IdentityDocumentType $type) => $type->value, IdentityDocumentType::forLegalRepresentative()))],
            'legal_representative_identification' => [$requiredLegal, 'nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z]+$/'],
            'total_assets' => [$requiredLegal, 'nullable', 'numeric', 'min:0', 'max:9999999999999999'],
            'total_liabilities' => [$requiredLegal, 'nullable', 'numeric', 'min:0', 'max:9999999999999999'],
            // Topes de 16 dígitos (columnas decimales); el patrimonio admite negativos.
            'total_equity' => [$requiredLegal, 'nullable', 'numeric', 'min:-9999999999999999', 'max:9999999999999999'],
            'in_insolvency' => ['boolean'],
            'other_activity_income' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999'],

            'monthly_income' => ['required', 'numeric', 'min:0', 'max:9999999999999999'],
            'other_income' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999'],
            // Comparación numérica del texto: "0", vacío o null no exigen el concepto.
            'other_income_activity' => [$this->other_income > 0 ? 'required' : 'nullable', 'string', 'max:255'],
            'foreign_currency_operations' => ['boolean'],
            'foreign_currency_detail' => [$this->foreign_currency_operations ? 'required' : 'nullable', 'string', 'max:255'],
            'has_foreign_accounts' => ['boolean'],
            'foreign_account_country_id' => [$this->has_foreign_accounts ? 'required' : 'nullable', 'integer', GeographicLocation::existsRule(GeographicLevel::Country)],
            'foreign_account_bank' => [$this->has_foreign_accounts ? 'required' : 'nullable', 'string', 'max:150'],
            'foreign_account_type' => [$this->has_foreign_accounts ? 'required' : 'nullable', 'string', 'max:100'],

            'manages_public_resources' => ['boolean'],
            'declares_pep' => ['boolean'],
            'public_office' => [$this->requiresPublicOffice() ? 'required' : 'nullable', 'string', 'max:150'],
            'pep_starts_on' => [$this->requiresPublicOffice() ? 'required' : 'nullable', 'date', 'before_or_equal:today'],
            // Fin del cargo vacío = sigue en el cargo; si se llena, no puede ser anterior al inicio.
            'pep_ends_on' => ['nullable', 'date', 'after_or_equal:pep_starts_on'],
            // En natural, Sí exige al enviar una fila del grupo familiar marcada como PEP (ProviderWorkflow::submit).
            'has_pep_relationship' => ['boolean'],
            // Datos del PEP con quien tiene relación (jurídica): obligatorios si responde Sí (el fin es opcional: vigente).
            'pep_relation_name' => [$this->requiresPepRelation() ? 'required' : 'nullable', 'string', 'min:3', 'max:255'],
            'pep_relation_identification' => [$this->requiresPepRelation() ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z]+$/'],
            'pep_relation_office' => [$this->requiresPepRelation() ? 'required' : 'nullable', 'string', 'max:150'],
            'pep_relation_starts_on' => [$this->requiresPepRelation() ? 'required' : 'nullable', 'date', 'before_or_equal:today'],
            'pep_relation_ends_on' => ['nullable', 'date', 'after_or_equal:pep_relation_starts_on'],
            'pep_relation_relationship' => [$this->requiresPepRelation() ? 'required' : 'nullable', Rule::in($this->options(ProviderVersion::RELATIONSHIP_CHARACTERISTIC_CODE))],

            // Ningún contacto es obligatorio al guardar; un rol sin datos se omite.
            'contacts' => ['array'],
            'contacts.*.name' => ['nullable', 'string', 'max:150'],
            // El cargo es obligatorio en todo contacto diligenciado.
            'contacts.*.job_title' => ['nullable', 'required_with:contacts.*.name,contacts.*.phone,contacts.*.email', 'string', 'max:100'],
            'contacts.*.phone' => ['nullable', 'string', 'max:50'],
            'contacts.*.email' => ['nullable', 'email:rfc', 'max:150'],
            'dispatch_schedule' => ['nullable', 'string', 'max:1000'],

            // Declaraciones: aquí solo booleanas; aceptarlas se exige en ProviderWorkflow::submit.
            'accepts_truthfulness' => ['boolean'],
            'accepts_data_processing' => ['boolean'],
            'accepts_information_received' => ['boolean'],
            'accepts_funds_origin' => ['boolean'],
            'accepts_electronic_means' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'identification.unique' => 'Ya existe un proveedor con esta identificación: vincúlelo a su proceso.',
            'identification.regex' => 'La identificación solo admite letras y números, sin puntos, guiones ni dígito de verificación.',
            'legal_representative_identification.regex' => 'La identificación solo admite letras y números.',
            'pep_relation_identification.regex' => 'La identificación solo admite letras y números.',
            'municipality_id.exists' => 'El municipio no pertenece al departamento elegido.',
            'birth_municipality_id.exists' => 'El municipio no pertenece al departamento elegido.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'person_type' => 'tipo de persona', 'document_type' => 'tipo de documento', 'identification' => 'identificación',
            'name' => $this->isNatural() ? 'nombres y apellidos' : 'razón social', 'email' => 'correo electrónico',
            'phone' => 'teléfono', 'address' => 'dirección', 'department_id' => 'departamento', 'municipality_id' => 'municipio',
            'country_id' => $this->isNatural() ? 'país de residencia' : 'país de constitución', 'economic_activity_id' => 'CIIU',
            'document_issued_on' => 'fecha de expedición', 'nationality_country_id' => 'nacionalidad', 'birth_date' => 'fecha de nacimiento',
            'education_level' => 'nivel de educación', 'residence_zone' => 'zona', 'protection_groups' => 'grupo de protección', 'protection_groups.*' => 'grupo de protección',
            'protection_group_other' => 'otro grupo de protección', 'occupation' => 'ocupación', 'occupation_other' => 'otra ocupación',
            'minor_representative_name' => 'representante del menor', 'minor_representative_identification' => 'identificación del representante',
            'tax_regime' => 'régimen tributario', 'company_type' => 'tipo de empresa', 'legal_representative_name' => 'representante legal',
            'legal_representative_document_type' => 'tipo de documento del representante', 'legal_representative_identification' => 'identificación del representante',
            'total_assets' => 'total de activos', 'total_liabilities' => 'total de pasivos', 'total_equity' => 'total de patrimonio',
            'monthly_income' => 'ingresos mensuales', 'other_income' => $this->isNatural() ? 'otros ingresos' : 'otros ingresos no operacionales',
            'other_income_activity' => $this->isNatural() ? 'actividad de otros ingresos' : 'concepto de otros ingresos',
            'other_activity_income' => 'ingresos derivados de otra actividad', 'pep_type' => 'tipo de PEP',
            'foreign_account_country_id' => 'país de la cuenta', 'foreign_account_bank' => 'entidad financiera', 'foreign_account_type' => 'tipo de cuenta',
            'foreign_currency_detail' => 'operaciones en moneda extranjera', 'public_office' => 'cargo público',
            'pep_starts_on' => 'inicio del cargo PEP', 'pep_ends_on' => 'fin del cargo PEP',
            'pep_relation_name' => 'nombre del PEP', 'pep_relation_identification' => 'identificación del PEP',
            'pep_relation_office' => 'cargo del PEP', 'pep_relation_starts_on' => 'inicio en el cargo del PEP',
            'pep_relation_ends_on' => 'fin en el cargo del PEP', 'pep_relation_relationship' => 'relación con el PEP', 'contacts.*.email' => 'correo del contacto', 'contacts.*.job_title' => 'cargo del contacto',
        ];
    }

    /**
     * Datos validados y limpios: los campos del formulario y los contactos por separado.
     *
     * @return array{data: array<string, mixed>, contacts: array<string, array{name: ?string, job_title: ?string, phone: ?string, email: ?string}>}
     */
    public function payload(): array
    {
        $validated = $this->sanitize($this->validate());
        $contacts = $validated['contacts'] ?? [];
        unset($validated['contacts']);

        return ['data' => $validated, 'contacts' => $contacts];
    }

    /**
     * Un contacto vacío por cada cargo fijo del formato.
     *
     * @return array<string, array{name: ?string, job_title: ?string, phone: ?string, email: ?string}>
     */
    public static function emptyContacts(): array
    {
        return collect(ProviderContactRole::cases())
            ->mapWithKeys(fn (ProviderContactRole $role) => [$role->value => ['name' => null, 'job_title' => null, 'phone' => null, 'email' => null]])
            ->all();
    }

    /**
     * Nombres de las opciones activas de una característica (lista blanca para Rule::in).
     *
     * @return list<string>
     */
    private function options(string $characteristicCode): array
    {
        return array_values(CharacteristicOption::forCharacteristicCode($characteristicCode)->keys()->map(fn ($name) => (string) $name)->values()->all());
    }

    /** El municipio debe ser una ciudad hija del departamento elegido (sin departamento, falla). */
    private function municipalityOf(?string $departmentId): Exists
    {
        return GeographicLocation::existsRule(GeographicLevel::City, $departmentId, withParent: true);
    }
}
