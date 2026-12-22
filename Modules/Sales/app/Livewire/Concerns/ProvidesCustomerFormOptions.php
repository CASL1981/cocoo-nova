<?php

declare(strict_types=1);

namespace Modules\Sales\App\Livewire\Concerns;

use App\Enums\GeographicLevel;
use App\Enums\IdentityDocumentType;
use App\Models\CharacteristicOption;
use App\Models\EconomicActivity;
use App\Models\GeographicLocation;
use Livewire\Attributes\Computed;
use Modules\Sales\App\Livewire\Forms\CustomerForm;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * Listas y buscador CIIU de los campos del formato de clientes (vista sales::livewire.customers.partials.customer-form-fields).
 *
 * Lo usa el modal interno (CustomerFormModal) y lo usará la página del cliente sin usuario (fase 3), para que ambos
 * muestren las mismas opciones: solo activas, más las ya guardadas aunque se hayan inactivado. El componente declara
 * la propiedad pública $form (CustomerForm).
 *
 * @property CustomerForm $form
 */
trait ProvidesCustomerFormOptions
{
    // Texto del buscador CIIU; el id elegido vive en el formulario.
    public string $activitySearch = '';

    /** Al cambiar el tipo de persona se propone CC (natural) o NIT (jurídica) si el documento ya no es válido. */
    public function updatedFormPersonType(): void
    {
        $types = array_map(fn (IdentityDocumentType $type) => $type->value, $this->form->personType()->documentTypes());

        if (! in_array($this->form->document_type, $types, true)) {
            $this->form->document_type = $this->form->isNatural() ? IdentityDocumentType::CitizenshipCard->value : IdentityDocumentType::Nit->value;
        }
    }

    /** Al cambiar el departamento se limpia el municipio. */
    public function updatedFormDepartmentId(): void
    {
        $this->form->municipality_id = null;
    }

    /** Igual que el anterior, para el lugar de nacimiento (persona natural). */
    public function updatedFormBirthDepartmentId(): void
    {
        $this->form->birth_municipality_id = null;
    }

    /** Fija el CIIU elegido (activos o el ya guardado) y muestra su descripción. */
    public function selectActivity(string $id): void
    {
        $activity = EconomicActivity::query()->selectable($this->form->version?->economic_activity_id)->find((int) $id);
        $this->form->economic_activity_id = $activity ? (string) $activity->id : null;
        $this->form->economic_activity_description = $activity?->description;
        $this->activitySearch = (string) $activity?->label();
    }

    /**
     * Sugerencias del buscador CIIU (máximo 15).
     *
     * @return array<int, string>
     */
    #[Computed]
    public function activityResults(): array
    {
        $term = trim($this->activitySearch);

        return EconomicActivity::query()->selectable($this->form->version?->economic_activity_id)
            ->when($term !== '', fn ($query) => $query->search($term))
            ->orderBy('code')->limit(15)->get()
            ->mapWithKeys(fn (EconomicActivity $activity) => [$activity->id => $activity->label()])
            ->all();
    }

    /**
     * Departamentos activos de Colombia (domicilio y nacimiento), más los guardados.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function departments(): array
    {
        return GeographicLocation::childOptions(GeographicLevel::Department, GeographicLocation::colombiaId(), $this->form->department_id)
            + GeographicLocation::childOptions(GeographicLevel::Department, GeographicLocation::colombiaId(), $this->form->birth_department_id);
    }

    /** @return array<int, string> */
    #[Computed]
    public function municipalities(): array
    {
        return GeographicLocation::childOptions(GeographicLevel::City, $this->form->department_id, $this->form->municipality_id);
    }

    /** @return array<int, string> */
    #[Computed]
    public function birthMunicipalities(): array
    {
        return GeographicLocation::childOptions(GeographicLevel::City, $this->form->birth_department_id, $this->form->birth_municipality_id);
    }

    /**
     * Países activos (residencia o constitución, nacionalidad y cuenta en el exterior), más los guardados.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function countries(): array
    {
        return GeographicLocation::options(GeographicLevel::Country, $this->form->country_id)
            + GeographicLocation::options(GeographicLevel::Country, $this->form->nationality_country_id)
            + GeographicLocation::options(GeographicLevel::Country, $this->form->foreign_account_country_id);
    }

    /**
     * Listas del formato desde Características (opciones activas más la guardada), por nombre corto de la vista.
     *
     * @return array<string, array<int|string, string>> (vendedores por id de usuario)
     */
    #[Computed]
    public function formOptions(): array
    {
        $version = $this->form->version;
        $customer = $version?->customer;

        return [
            'occupation' => CharacteristicOption::forCharacteristicCode(CustomerVersion::OCCUPATION_CHARACTERISTIC_CODE, $version?->occupation)->all(),
            'education_level' => CharacteristicOption::forCharacteristicCode(CustomerVersion::EDUCATION_LEVEL_CHARACTERISTIC_CODE, $version?->education_level)->all(),
            'protection_group' => CharacteristicOption::forCharacteristicCode(CustomerVersion::PROTECTION_GROUP_CHARACTERISTIC_CODE)->all(),
            'tax_regime' => CharacteristicOption::forCharacteristicCode(CustomerVersion::TAX_REGIME_CHARACTERISTIC_CODE, $version?->tax_regime)->all(),
            'company_type' => CharacteristicOption::forCharacteristicCode(CustomerVersion::COMPANY_TYPE_CHARACTERISTIC_CODE, $version?->company_type)->all(),
            'price_list' => Customer::priceListOptions($customer?->price_list),
            'commercial_segment' => Customer::segmentOptions($customer?->commercial_segment),
            'seller' => Customer::sellerOptions($customer?->seller_id),
        ];
    }

    /** Llena el texto del buscador CIIU con la actividad guardada en la versión. */
    protected function fillActivitySearch(CustomerVersion $version): void
    {
        $this->activitySearch = (string) $version->economicActivity?->label();
    }
}
