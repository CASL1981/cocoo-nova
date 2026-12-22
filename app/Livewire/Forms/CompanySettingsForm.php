<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Enums\ManagementApprovalMode;
use App\Enums\ProviderScope;
use App\Livewire\Concerns\SanitizesPayload;
use App\Models\User;
use App\Settings\CompanySettings;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Livewire\Form;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Formulario de los datos de la empresa (configuración global).
 * El logo se valida y guarda aparte, en el componente y en UpdateCompanySettings.
 */
final class CompanySettingsForm extends Form
{
    use SanitizesPayload;

    public string $legal_name = '';

    public string $nit = '';

    public ?string $address = null;

    public ?string $city = null;

    public ?string $phone = null;

    public ?string $email = null;

    public ?string $website = null;

    // Representante legal: firma como empleador los contratos de trabajo.
    public ?string $legal_representative_name = null;

    public ?string $legal_representative_identification = null;

    public ?string $legal_representative_expedition_place = null;

    public ?string $legal_representative_title = null;

    // Oficial de cumplimiento (revisa a los proveedores PEP).
    public ?int $compliance_officer_id = null;

    // Oficial de cumplimiento suplente (mismas facultades del principal).
    public ?int $compliance_alternate_officer_id = null;

    /**
     * SMMLV por año, como filas editables.
     *
     * @var list<array{year: int|string, amount: int|string}>
     */
    public array $minimum_wages = [];

    // Múltiplo del SMMLV desde el cual se exige el FO-300-01 a un proveedor.
    // Por defecto 2: con un SMMLV de 1.423.500 (2025), el formato aplica a compras mayores a 2.847.000.
    public int|string $provider_form_wage_multiplier = 2;

    // Cómo aprueba la Gerencia a los proveedores PEP (ManagementApprovalMode).
    // Por defecto 'physical': se registra la firma física, informativa y sin bloquear.
    public string $provider_pep_management_approval = 'physical';

    // Enlace del FO-300-01 también para proveedores sin formato aprobado (su primer formato). Defecto: true.
    public bool $provider_invitation_without_approved_form = true;

    // Sitio y tiempo de entrega por defecto de las órdenes de compra.
    public ?string $purchase_delivery_place = null;

    public ?string $purchase_delivery_time = null;

    /** @var list<string> Cargos que verifican proveedores administrativos (vacío = cualquiera con permiso). */
    public array $administrative_verifier_positions = [];

    /** @var list<string> Cargos que verifican proveedores comerciales (vacío = cualquiera con permiso). */
    public array $commercial_verifier_positions = [];

    // Cómo aprueba la Gerencia a los clientes PEP y asociados (ManagementApprovalMode). Defecto 'physical'.
    public string $customer_pep_management_approval = 'physical';

    /** @var list<string> Cargos que verifican el formato de clientes (vacío = cualquiera con permiso). */
    public array $customer_verifier_positions = [];

    /** @var list<string> */
    public array $customer_seller_positions = [];

    public bool $customer_invitation_without_approved_form = true;

    /**
     * Carga la configuración guardada. El SMMLV (mapa año => valor) se convierte en filas
     * ordenadas del año más reciente al más antiguo: ['2024' => 1300000, '2025' => 1423500]
     * → [['year' => 2025, 'amount' => 1423500], ['year' => 2024, 'amount' => 1300000]].
     * Los cargos verificadores pasan a texto porque así los maneja el select múltiple.
     */
    public function setSettings(CompanySettings $settings): void
    {
        $this->fill([
            'legal_name' => $settings->legal_name,
            'nit' => $settings->nit,
            'address' => $settings->address,
            'city' => $settings->city,
            'phone' => $settings->phone,
            'email' => $settings->email,
            'website' => $settings->website,
            'legal_representative_name' => $settings->legal_representative_name,
            'legal_representative_identification' => $settings->legal_representative_identification,
            'legal_representative_expedition_place' => $settings->legal_representative_expedition_place,
            'legal_representative_title' => $settings->legal_representative_title,
            'compliance_officer_id' => $settings->compliance_officer_id,
            'compliance_alternate_officer_id' => $settings->compliance_alternate_officer_id,
            'provider_form_wage_multiplier' => $settings->provider_form_wage_multiplier,
            'provider_pep_management_approval' => $settings->managementApprovalMode()->value,
            'provider_invitation_without_approved_form' => $settings->provider_invitation_without_approved_form,
            'purchase_delivery_place' => $settings->purchase_delivery_place,
            'purchase_delivery_time' => $settings->purchase_delivery_time,
            'administrative_verifier_positions' => array_map('strval', $settings->verifierPositions(ProviderScope::Administrative)),
            'commercial_verifier_positions' => array_map('strval', $settings->verifierPositions(ProviderScope::Commercial)),
            'customer_pep_management_approval' => $settings->customerManagementApprovalMode()->value,
            'customer_verifier_positions' => array_map('strval', $settings->customerVerifierPositions()),
            'customer_seller_positions' => array_map('strval', $settings->customerSellerPositions()),
            'customer_invitation_without_approved_form' => $settings->customer_invitation_without_approved_form,
        ]);

        $wages = $settings->minimum_wages;
        krsort($wages);
        $this->minimum_wages = array_map(
            fn (string|int $year, int $amount) => ['year' => (int) $year, 'amount' => $amount],
            array_keys($wages), $wages,
        );
    }

    /**
     * Agrega una fila para el SMMLV de un nuevo año, al principio de la lista y con el valor vacío.
     * Año propuesto = el mayor registrado + 1 (ej. hay 2024 y 2025 → 2026), o el año en curso si no hay filas.
     */
    public function addMinimumWage(): void
    {
        $years = array_map(fn (array $row) => (int) $row['year'], $this->minimum_wages);
        array_unshift($this->minimum_wages, ['year' => $years === [] ? (int) date('Y') : max($years) + 1, 'amount' => '']);
    }

    /** Quita la fila $index y reindexa (0, 1, 2...) para que los errores de validación apunten a la fila correcta. */
    public function removeMinimumWage(int $index): void
    {
        $this->minimum_wages = array_values(array_filter(
            $this->minimum_wages,
            fn (int $key) => $key !== $index,
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * Reglas: al menos un SMMLV, años entre 2000 y 2100 sin repetir, valores enteros positivos;
     * múltiplo entre 1 y 100; oficiales de cumplimiento = usuarios no eliminados y distintos entre sí;
     * cargos verificadores = opciones vigentes de la característica Cargos de Talento Humano.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'legal_name' => ['required', 'string', 'min:3', 'max:150'],
            // Solo dígitos, con dígito de verificación opcional separado por guion (ej. 812001561-1).
            'nit' => ['required', 'string', 'regex:/^\d{6,12}(-\d)?$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'legal_representative_name' => ['nullable', 'string', 'max:150'],
            'legal_representative_identification' => ['nullable', 'string', 'max:30'],
            'legal_representative_expedition_place' => ['nullable', 'string', 'max:100'],
            'legal_representative_title' => ['nullable', 'string', 'max:100'],
            'compliance_officer_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')->whereNull('deleted_at')],
            'compliance_alternate_officer_id' => ['nullable', 'integer', 'different:compliance_officer_id',
                Rule::exists(User::class, 'id')->whereNull('deleted_at')],
            'minimum_wages' => ['array', 'min:1'],
            'minimum_wages.*.year' => ['required', 'integer', 'between:2000,2100', 'distinct'],
            'minimum_wages.*.amount' => ['required', 'integer', 'min:1', 'max:999999999'],
            'provider_form_wage_multiplier' => ['required', 'integer', 'min:1', 'max:100'],
            'provider_pep_management_approval' => ['required', Rule::enum(ManagementApprovalMode::class)],
            'provider_invitation_without_approved_form' => ['boolean'],
            'purchase_delivery_place' => ['nullable', 'string', 'max:255'],
            'purchase_delivery_time' => ['nullable', 'string', 'max:100'],
            'administrative_verifier_positions' => ['array'],
            'administrative_verifier_positions.*' => ['integer', $this->positionRule()],
            'commercial_verifier_positions' => ['array'],
            'commercial_verifier_positions.*' => ['integer', $this->positionRule()],
            'customer_pep_management_approval' => ['required', Rule::enum(ManagementApprovalMode::class)],
            'customer_verifier_positions' => ['array'],
            'customer_verifier_positions.*' => ['integer', $this->positionRule()],
            'customer_seller_positions' => ['array'],
            'customer_seller_positions.*' => ['integer', $this->positionRule()],
            'customer_invitation_without_approved_form' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'nit.regex' => 'El NIT debe tener solo dígitos y, si aplica, el dígito de verificación separado por guion (ej. 812001561-1).',
            'minimum_wages.min' => 'Registre al menos el SMMLV del año en curso.',
            'compliance_alternate_officer_id.different' => 'El suplente debe ser una persona distinta del oficial principal.',
            'minimum_wages.*.year.distinct' => 'El año está repetido.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'minimum_wages.*.year' => 'año', 'minimum_wages.*.amount' => 'SMMLV',
            'legal_representative_name' => 'nombre del representante legal', 'legal_representative_identification' => 'cédula del representante legal',
            'legal_representative_expedition_place' => 'lugar de expedición', 'legal_representative_title' => 'cargo del representante legal',
            'compliance_officer_id' => 'oficial de cumplimiento', 'compliance_alternate_officer_id' => 'oficial de cumplimiento suplente',
            'provider_form_wage_multiplier' => 'múltiplo del SMMLV',
            'provider_pep_management_approval' => 'aprobación de Gerencia',
            'provider_invitation_without_approved_form' => 'enlace sin FO-300-01 aprobado',
            'purchase_delivery_place' => 'sitio de entrega', 'purchase_delivery_time' => 'tiempo de entrega',
            'administrative_verifier_positions.*' => 'cargo verificador', 'commercial_verifier_positions.*' => 'cargo verificador',
            'customer_pep_management_approval' => 'aprobación de Gerencia de clientes', 'customer_verifier_positions.*' => 'cargo verificador', 'customer_seller_positions.*' => 'cargo de vendedor',
            'customer_invitation_without_approved_form' => 'enlace sin formato de cliente aprobado',
        ];
    }

    /**
     * Datos validados con el SMMLV como mapa año => valor, como lo guarda CompanySettings.
     * - minimum_wages: filas → mapa ordenado por año ascendente (ej. ['2024' => 1300000, '2025' => 1423500]).
     * - provider_verifier_positions: une las dos listas en un mapa por alcance
     *   (['administrative' => [3, 7], 'commercial' => []]), sin repetidos; vacío = sin restricción.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());

        $wages = [];
        foreach ($this->minimum_wages as $row) {
            $wages[(string) $row['year']] = (int) $row['amount'];
        }
        ksort($wages);

        $data['minimum_wages'] = $wages;
        $data['provider_form_wage_multiplier'] = (int) $data['provider_form_wage_multiplier'];
        $data['provider_invitation_without_approved_form'] = (bool) $data['provider_invitation_without_approved_form'];
        $data['provider_verifier_positions'] = [
            ProviderScope::Administrative->value => array_values(array_unique(array_map('intval', $this->administrative_verifier_positions))),
            ProviderScope::Commercial->value => array_values(array_unique(array_map('intval', $this->commercial_verifier_positions))),
        ];
        unset($data['administrative_verifier_positions'], $data['commercial_verifier_positions']);
        $data['customer_verifier_positions'] = array_values(array_unique(array_map('intval', $this->customer_verifier_positions)));
        $data['customer_seller_positions'] = array_values(array_unique(array_map('intval', $this->customer_seller_positions)));
        $data['customer_invitation_without_approved_form'] = (bool) $data['customer_invitation_without_approved_form'];

        return $data;
    }

    /** Cargo existente de la característica Cargos de Talento Humano. */
    private function positionRule(): Exists
    {
        return Rule::exists(HrCharacteristicOption::class, 'id')->whereNull('deleted_at')
            ->whereIn('hr_characteristic_id', HrCharacteristic::query()->where('code', HrCharacteristic::POSITIONS_CODE)->pluck('id')->all());
    }
}
