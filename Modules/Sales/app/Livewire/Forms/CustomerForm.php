<?php

declare(strict_types=1);

namespace Modules\Sales\App\Livewire\Forms;

use App\Enums\GeographicLevel;
use App\Enums\IdentityDocumentType;
use App\Enums\PersonType;
use App\Enums\ResidenceZone;
use App\Livewire\Concerns\SanitizesPayload;
use App\Models\CharacteristicOption;
use App\Models\EconomicActivity;
use App\Models\GeographicLocation;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Livewire\Form;
use Modules\Sales\App\Enums\CustomerChannel;
use Modules\Sales\App\Enums\CustomerContactRole;
use Modules\Sales\App\Enums\CustomerLinkedBy;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * Formulario del formato de clientes: FO-300-14 v15 (persona natural) o FO-300-36 v5 (persona jurídica), más el
 * espacio reservado de la empresa (asociado, vinculado por, listado de precio, canal y segmento comercial).
 *
 * Los obligatorios dependen del tipo de persona y de las respuestas (ocupación "Otro" o "Independiente", PEP,
 * moneda extranjera, cuentas en el exterior, menor de edad). Las declaraciones se exigen al enviar (fase 2), no al
 * guardar el Borrador. Patrón de reglas: $requiredNatural / $requiredLegal ('required' para el tipo que usa el
 * campo, 'nullable' para el otro); SaveCustomerVersion limpia los campos del tipo que no aplica y calcula PEP y riesgo.
 */
final class CustomerForm extends Form
{
    use SanitizesPayload;

    /** Opción de las listas de Características que obliga a especificar "¿Cuál?". */
    public const OTHER_OPTION = 'Otro';

    /** Ocupación que pide la "Actividad económica (para independientes)". */
    public const INDEPENDENT_OPTION = 'Independiente';

    // Versión en edición; null al registrar un cliente nuevo.
    public ?CustomerVersion $version = null;

    // Cliente con un formato aprobado: identificación y tipo de persona no se editan.
    public bool $identityLocked = false;

    // Se valida el espacio reservado de la empresa (false solo en la página del cliente). Lo fija payload() en la
    // misma petición: no es una propiedad pública que el navegador pueda cambiar.
    protected bool $withInternal = true;

    // Por defecto persona jurídica con NIT; al cambiar a natural el modal ajusta el documento.
    public string $person_type = 'legal';

    public string $document_type = 'NIT';

    public string $identification = '';

    public string $name = '';

    public ?string $email = null;

    public ?string $phone = null;

    public ?string $address = null;

    // Ids de geographic_locations como texto (valor del select).
    public ?string $department_id = null;

    public ?string $municipality_id = null;

    // País de residencia (natural) o de constitución (jurídica).
    public ?string $country_id = null;

    public ?string $economic_activity_id = null;

    // Descripción del CIIU elegido: solo se muestra (la fija SaveCustomerVersion).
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

    public ?string $independent_activity = null;

    public ?string $minor_representative_name = null;

    public ?string $minor_representative_identification = null;

    // Persona jurídica.
    public ?string $tax_regime = null;

    public ?string $company_type = null;

    public ?string $legal_representative_name = null;

    public ?string $legal_representative_document_type = null;

    public ?string $legal_representative_identification = null;

    // Cifras en pesos enteros sin formato (las envía <x-forms.money>).
    public ?string $total_assets = null;

    public ?string $total_liabilities = null;

    // Puede ser negativo; se digita, no se calcula.
    public ?string $total_equity = null;

    public ?string $monthly_income = null;

    // Natural: otros ingresos; jurídica: otros ingresos no operacionales o derivados de otra actividad.
    public ?string $other_income = null;

    // Natural: "¿Cuál actividad?" de los otros ingresos (obligatoria si son mayores que cero).
    public ?string $other_income_activity = null;

    public bool $in_insolvency = false;

    public bool $foreign_currency_operations = false;

    public ?string $foreign_currency_detail = null;

    public bool $has_foreign_accounts = false;

    public ?string $foreign_account_country_id = null;

    public ?string $foreign_account_bank = null;

    public ?string $foreign_account_type = null;

    // PEP.
    public bool $manages_public_resources = false;

    public bool $declares_pep = false;

    public ?string $public_office = null;

    public ?string $pep_starts_on = null;

    public ?string $pep_ends_on = null;

    public bool $has_pep_relationship = false;

    /** @var array<string, array{name: ?string, job_title: ?string, phone: ?string, email: ?string}> Por valor de CustomerContactRole. */
    public array $contacts = [];

    public ?string $orders_reception_schedule = null;

    // Declaraciones: falsas por defecto; guardar el Borrador no las exige.
    public bool $accepts_truthfulness = false;

    public bool $accepts_data_processing = false;

    public bool $accepts_information_received = false;

    public bool $accepts_funds_origin = false;

    public bool $accepts_value_transfer = false;

    public bool $accepts_credit_bureau = false;

    // Espacio reservado de la empresa (se guarda en el cliente, no en la versión).
    public bool $is_associate = false;

    public string $linked_by = 'company';

    public ?string $linker_name = null;

    // Vendedor (usuario) cuando el cliente lo vincula un vendedor; su nombre se copia en linker_name.
    public ?string $seller_id = null;

    public ?string $price_list = null;

    public ?string $channel = null;

    public ?string $commercial_segment = null;

    /**
     * Carga una versión para editar: cada campo de CustomerVersion::FORM_FIELDS adaptado al tipo del campo
     * (enums por su valor, fechas Y-m-d, números como texto), los contactos por rol y el espacio reservado del cliente.
     */
    public function setVersion(CustomerVersion $version): void
    {
        $this->version = $version;
        $customer = $version->customer;
        $this->identityLocked = $customer->isIdentityLocked();

        $values = [];
        foreach (CustomerVersion::FORM_FIELDS as $field) {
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
        $this->economic_activity_description = $version->economic_activity_description;

        $this->is_associate = $customer->is_associate;
        $this->linked_by = $customer->linked_by->value;
        $this->linker_name = $customer->linker_name;
        $this->seller_id = $customer->seller_id === null ? null : (string) $customer->seller_id;
        $this->price_list = $customer->price_list;
        $this->channel = $customer->channel?->value;
        $this->commercial_segment = $customer->commercial_segment;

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

    public function isNatural(): bool
    {
        return $this->personType() === PersonType::Natural;
    }

    /** Cargo público y sus fechas: si administra recursos públicos o se declara PEP. */
    public function requiresPublicOffice(): bool
    {
        return $this->manages_public_resources || $this->declares_pep;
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

    /** El vendedor (usuario) es obligatorio cuando lo vincula un vendedor. */
    public function requiresSeller(): bool
    {
        return $this->linked_by === CustomerLinkedBy::Seller->value;
    }

    /**
     * Reglas condicionales principales:
     * - Natural: expedición, nacimiento, educación, zona, grupos de protección y ocupación; nacionalidad con CE o
     *   pasaporte; representante con RC o TI; actividad para independientes con ocupación "Independiente"; CIIU opcional.
     * - Jurídica: CIIU, régimen, tipo de empresa, representante legal y activos/pasivos/patrimonio.
     * - Ambos: ingresos mensuales; moneda extranjera y cuenta en el exterior si responde Sí; cargo público e inicio
     *   si administra recursos públicos o se declara PEP.
     * - Espacio reservado: vinculado por, listado de precio, canal y segmento (opciones activas más la guardada).
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        $natural = $this->isNatural();
        $requiredNatural = $natural ? 'required' : 'nullable';
        $requiredLegal = $natural ? 'nullable' : 'required';
        $money = ['numeric', 'min:0', 'max:9999999999999999'];
        $customer = $this->version?->customer;

        return [
            'person_type' => ['required', Rule::enum(PersonType::class)],
            'document_type' => ['required', Rule::in(array_map(fn (IdentityDocumentType $type) => $type->value, $this->personType()->documentTypes()))],
            // Letras y números sin puntos, guiones ni DV. Único entre clientes, incluidos eliminados.
            'identification' => [
                'required', 'string', 'max:20', 'regex:/^[0-9A-Za-z]+$/',
                Rule::unique(Customer::class, 'identification')->ignore($this->version?->customer_id),
            ],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:150'],
            'phone' => ['required', 'string', 'max:50'],
            'address' => ['required', 'string', 'max:255'],
            'department_id' => ['required', 'integer', GeographicLocation::existsRule(GeographicLevel::Department)],
            'municipality_id' => ['required', 'integer', $this->municipalityOf($this->department_id)],
            'country_id' => ['required', 'integer', GeographicLocation::existsRule(GeographicLevel::Country)],
            // CIIU: obligatorio en jurídica, "si aplica" en natural; activos más el ya guardado.
            'economic_activity_id' => [$requiredLegal, 'nullable', 'integer', EconomicActivity::selectableRule($this->version?->economic_activity_id)],

            'document_issued_on' => [$requiredNatural, 'nullable', 'date', 'before_or_equal:today'],
            'nationality_country_id' => [$natural && $this->requiresNationality() ? 'required' : 'nullable', 'integer', GeographicLocation::existsRule(GeographicLevel::Country)],
            'birth_date' => [$requiredNatural, 'nullable', 'date', 'before:today'],
            'birth_department_id' => ['nullable', 'integer', GeographicLocation::existsRule(GeographicLevel::Department)],
            'birth_municipality_id' => ['nullable', 'integer', $this->municipalityOf($this->birth_department_id)],
            'education_level' => [$requiredNatural, 'nullable', Rule::in($this->options(CustomerVersion::EDUCATION_LEVEL_CHARACTERISTIC_CODE, $this->version?->education_level))],
            'residence_zone' => [$requiredNatural, 'nullable', Rule::enum(ResidenceZone::class)],
            'protection_groups' => [$requiredNatural, 'nullable', 'array', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_array($value) && in_array(CustomerVersion::PROTECTION_GROUP_NONE, $value, true) && count($value) > 1) {
                    $fail('"'.CustomerVersion::PROTECTION_GROUP_NONE.'" no se combina con otros grupos de protección.');
                }
            }],
            'protection_groups.*' => ['distinct', Rule::in($this->options(CustomerVersion::PROTECTION_GROUP_CHARACTERISTIC_CODE))],
            'protection_group_other' => [$natural && in_array(self::OTHER_OPTION, $this->protection_groups, true) ? 'required' : 'nullable', 'string', 'max:150'],
            'occupation' => [$requiredNatural, 'nullable', Rule::in($this->options(CustomerVersion::OCCUPATION_CHARACTERISTIC_CODE, $this->version?->occupation))],
            'occupation_other' => [$natural && $this->occupation === self::OTHER_OPTION ? 'required' : 'nullable', 'string', 'max:150'],
            'employer_name' => ['nullable', 'string', 'max:255'],
            'independent_activity' => [$natural && $this->occupation === self::INDEPENDENT_OPTION ? 'required' : 'nullable', 'string', 'max:255'],
            'minor_representative_name' => [$natural && $this->isMinor() ? 'required' : 'nullable', 'string', 'max:255'],
            'minor_representative_identification' => [$natural && $this->isMinor() ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z]+$/'],

            'tax_regime' => [$requiredLegal, 'nullable', Rule::in($this->options(CustomerVersion::TAX_REGIME_CHARACTERISTIC_CODE, $this->version?->tax_regime))],
            'company_type' => [$requiredLegal, 'nullable', Rule::in($this->options(CustomerVersion::COMPANY_TYPE_CHARACTERISTIC_CODE, $this->version?->company_type))],
            'legal_representative_name' => [$requiredLegal, 'nullable', 'string', 'max:255'],
            'legal_representative_document_type' => [$requiredLegal, 'nullable', Rule::in(array_map(fn (IdentityDocumentType $type) => $type->value, IdentityDocumentType::forLegalRepresentative()))],
            'legal_representative_identification' => [$requiredLegal, 'nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z]+$/'],
            'total_assets' => [$requiredLegal, 'nullable', ...$money],
            'total_liabilities' => [$requiredLegal, 'nullable', ...$money],
            'total_equity' => [$requiredLegal, 'nullable', 'numeric', 'min:-9999999999999999', 'max:9999999999999999'],

            'monthly_income' => ['required', ...$money],
            'other_income' => ['nullable', ...$money],
            'other_income_activity' => [$natural && $this->other_income > 0 ? 'required' : 'nullable', 'string', 'max:255'],
            'in_insolvency' => ['boolean'],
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
            'pep_ends_on' => ['nullable', 'date', 'after_or_equal:pep_starts_on'],
            'has_pep_relationship' => ['boolean'],

            'contacts' => ['array'],
            'contacts.*.name' => ['nullable', 'string', 'max:150'],
            'contacts.*.job_title' => ['nullable', 'required_with:contacts.*.name,contacts.*.phone,contacts.*.email', 'string', 'max:100'],
            'contacts.*.phone' => ['nullable', 'string', 'max:50'],
            'contacts.*.email' => ['nullable', 'email:rfc', 'max:150'],
            'orders_reception_schedule' => ['nullable', 'string', 'max:1000'],

            'accepts_truthfulness' => ['boolean'],
            'accepts_data_processing' => ['boolean'],
            'accepts_information_received' => ['boolean'],
            'accepts_funds_origin' => ['boolean'],
            'accepts_value_transfer' => ['boolean'],
            'accepts_credit_bureau' => ['boolean'],

            // El espacio reservado de la empresa no se valida en la página del cliente (no lo ve ni lo cambia).
            ...($this->withInternal ? [
                'is_associate' => ['boolean'],
                'linked_by' => ['required', Rule::enum(CustomerLinkedBy::class)],
                'linker_name' => ['nullable', 'string', 'max:150'],
                'seller_id' => [$this->requiresSeller() ? 'required' : 'nullable', Rule::in(array_keys(Customer::sellerOptions($customer?->seller_id)))],
                'price_list' => ['required', Rule::in(array_keys(Customer::priceListOptions($customer?->price_list)))],
                'channel' => ['required', Rule::enum(CustomerChannel::class)],
                'commercial_segment' => ['required', Rule::in(array_keys(Customer::segmentOptions($customer?->commercial_segment)))],
            ] : []),
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'identification.unique' => 'Ya existe un cliente con esta identificación.',
            'identification.regex' => 'La identificación solo admite letras y números, sin puntos, guiones ni dígito de verificación.',
            'legal_representative_identification.regex' => 'La identificación solo admite letras y números.',
            'minor_representative_identification.regex' => 'La identificación solo admite letras y números.',
            'municipality_id.exists' => 'El municipio no pertenece al departamento elegido.',
            'birth_municipality_id.exists' => 'El municipio no pertenece al departamento elegido.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        $natural = $this->isNatural();

        return [
            'person_type' => 'tipo de persona', 'document_type' => 'tipo de documento', 'identification' => 'identificación',
            'name' => $natural ? 'nombres y apellidos' : 'razón social', 'email' => 'correo electrónico',
            'phone' => 'teléfono', 'address' => 'dirección', 'department_id' => 'departamento', 'municipality_id' => 'municipio',
            'country_id' => $natural ? 'país de residencia' : 'país de constitución', 'economic_activity_id' => 'CIIU',
            'document_issued_on' => 'fecha de expedición', 'nationality_country_id' => 'nacionalidad', 'birth_date' => 'fecha de nacimiento',
            'education_level' => 'nivel de educación', 'residence_zone' => 'zona', 'protection_groups' => 'grupo de protección', 'protection_groups.*' => 'grupo de protección',
            'protection_group_other' => 'otro grupo de protección', 'occupation' => 'ocupación', 'occupation_other' => 'otra ocupación',
            'independent_activity' => 'actividad económica (independientes)', 'employer_name' => 'empresa donde labora',
            'minor_representative_name' => 'representante del menor', 'minor_representative_identification' => 'identificación del representante',
            'tax_regime' => 'régimen tributario', 'company_type' => 'tipo de empresa', 'legal_representative_name' => 'representante legal',
            'legal_representative_document_type' => 'tipo de documento del representante', 'legal_representative_identification' => 'identificación del representante',
            'total_assets' => 'total de activos', 'total_liabilities' => 'total de pasivos', 'total_equity' => 'total de patrimonio',
            'monthly_income' => 'ingresos mensuales', 'other_income' => 'otros ingresos', 'other_income_activity' => 'actividad de los otros ingresos',
            'foreign_currency_detail' => 'operaciones en moneda extranjera', 'foreign_account_country_id' => 'país de la cuenta',
            'foreign_account_bank' => 'entidad financiera', 'foreign_account_type' => 'tipo de cuenta', 'public_office' => 'cargo público',
            'pep_starts_on' => 'inicio del cargo PEP', 'pep_ends_on' => 'fin del cargo PEP',
            'contacts.*.email' => 'correo del contacto', 'contacts.*.job_title' => 'cargo del contacto',
            'orders_reception_schedule' => 'recepción de pedidos', 'linked_by' => 'vinculado por', 'linker_name' => 'nombre de quien vincula', 'seller_id' => 'vendedor',
            'price_list' => 'listado de precio', 'channel' => 'canal', 'commercial_segment' => 'segmento comercial',
        ];
    }

    /**
     * Datos validados y limpios separados en: campos de la versión, contactos y espacio reservado del cliente.
     * $withInternal = false en la página del cliente: no valida el espacio reservado y lo devuelve vacío (no se toca).
     *
     * @return array{data: array<string, mixed>, contacts: array<string, array{name: ?string, job_title: ?string, phone: ?string, email: ?string}>, internal: array<string, mixed>}
     */
    public function payload(bool $withInternal = true): array
    {
        $this->withInternal = $withInternal;
        $validated = $this->sanitize($this->validate());
        $contacts = $validated['contacts'] ?? [];
        $internal = $withInternal ? array_intersect_key($validated, array_flip(Customer::INTERNAL_FIELDS)) : [];

        return [
            'data' => array_intersect_key($validated, array_flip(CustomerVersion::FORM_FIELDS)),
            'contacts' => $contacts,
            'internal' => $internal,
        ];
    }

    /**
     * Un contacto vacío por cada fila fija del formato.
     *
     * @return array<string, array{name: ?string, job_title: ?string, phone: ?string, email: ?string}>
     */
    public static function emptyContacts(): array
    {
        return collect(CustomerContactRole::cases())
            ->mapWithKeys(fn (CustomerContactRole $role) => [$role->value => ['name' => null, 'job_title' => null, 'phone' => null, 'email' => null]])
            ->all();
    }

    /**
     * Nombres de las opciones activas de una característica, más la ya guardada (lista blanca para Rule::in).
     *
     * @return list<string>
     */
    private function options(string $characteristicCode, ?string $keep = null): array
    {
        return array_values(CharacteristicOption::forCharacteristicCode($characteristicCode, $keep)->keys()->map(fn ($name) => (string) $name)->all());
    }

    /** El municipio debe ser una ciudad hija del departamento elegido. */
    private function municipalityOf(?string $departmentId): Exists
    {
        return GeographicLocation::existsRule(GeographicLevel::City, $departmentId, withParent: true);
    }
}
