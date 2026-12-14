<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Enums\GeographicLevel;
use App\Enums\IdentityDocumentType;
use App\Livewire\Forms\ProviderForm;
use App\Models\CharacteristicOption;
use App\Models\EconomicActivity;
use App\Models\GeographicLocation;
use App\Models\ProviderVersion;
use Livewire\Attributes\Computed;

/**
 * Listas y buscadores de los campos del FO-300-01 (vista livewire.providers.partials.provider-form-fields).
 *
 * Lo usan el modal interno (ProviderFormModal) y la página del proveedor sin usuario (ProviderPortal, 2026-12-11),
 * para que los dos muestren las mismas opciones: solo activas, más las ya guardadas aunque se hayan inactivado.
 * El componente declara la propiedad pública $form (ProviderForm).
 *
 * @property ProviderForm $form
 */
trait ProvidesProviderFormOptions
{
    // Textos de los buscadores CIIU; el id elegido vive en el formulario.
    public string $activitySearch = '';

    public string $employerActivitySearch = '';

    /**
     * Al cambiar el tipo de persona, si el documento actual no es válido para él se propone uno
     * por defecto: CC para natural y NIT para jurídica. Si sigue siendo válido, se conserva.
     */
    public function updatedFormPersonType(): void
    {
        $types = array_map(fn (IdentityDocumentType $type) => $type->value, $this->form->personType()->documentTypes());

        if (! in_array($this->form->document_type, $types, true)) {
            $this->form->document_type = $this->form->isNatural() ? IdentityDocumentType::CitizenshipCard->value : IdentityDocumentType::Nit->value;
        }
    }

    /** Al cambiar el departamento se limpia el municipio (pertenecía al departamento anterior). */
    public function updatedFormDepartmentId(): void
    {
        $this->form->municipality_id = null;
    }

    /** Igual que el anterior, para el lugar de nacimiento (persona natural). */
    public function updatedFormBirthDepartmentId(): void
    {
        $this->form->birth_municipality_id = null;
    }

    /**
     * Fija el CIIU elegido en el buscador. Solo acepta activos o el ya guardado; un id no válido
     * deja el campo vacío (lo detiene la validación al guardar). La descripción de la actividad se llena con la
     * del CIIU (2026-12-10; ej. 4645 → "Comercio al por mayor de productos farmacéuticos…").
     */
    public function selectActivity(string $id): void
    {
        $activity = EconomicActivity::query()->selectable($this->form->version?->economic_activity_id)->find((int) $id);
        $this->form->economic_activity_id = $activity ? (string) $activity->id : null;
        $this->form->economic_activity_description = $activity?->description;
        $this->activitySearch = (string) $activity?->label();
    }

    /** Igual que selectActivity(), para el CIIU del empleador (persona natural empleada). */
    public function selectEmployerActivity(string $id): void
    {
        $activity = EconomicActivity::query()->selectable($this->form->version?->employer_economic_activity_id)->find((int) $id);
        $this->form->employer_economic_activity_id = $activity ? (string) $activity->id : null;
        $this->employerActivitySearch = (string) $activity?->label();
    }

    /**
     * Sugerencias del buscador CIIU del proveedor (máximo 15).
     *
     * @return array<int, string>
     */
    #[Computed]
    public function activityResults(): array
    {
        return $this->searchActivities($this->activitySearch, $this->form->version?->economic_activity_id);
    }

    /**
     * Sugerencias del buscador CIIU del empleador.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function employerActivityResults(): array
    {
        return $this->searchActivities($this->employerActivitySearch, $this->form->version?->employer_economic_activity_id);
    }

    /**
     * Departamentos activos de Colombia para la dirección y el nacimiento. Se unen (+) dos
     * listas para conservar tanto el departamento guardado de la dirección como el de nacimiento
     * aunque alguno esté inactivo; las llaves repetidas se toman una sola vez.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function departments(): array
    {
        return GeographicLocation::childOptions(GeographicLevel::Department, GeographicLocation::colombiaId(), $this->form->department_id)
            + GeographicLocation::childOptions(GeographicLevel::Department, GeographicLocation::colombiaId(), $this->form->birth_department_id);
    }

    /**
     * Ciudades activas del departamento de la dirección, más la ya guardada.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function municipalities(): array
    {
        return GeographicLocation::childOptions(GeographicLevel::City, $this->form->department_id, $this->form->municipality_id);
    }

    /**
     * Ciudades activas del departamento de nacimiento, más la ya guardada.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function birthMunicipalities(): array
    {
        return GeographicLocation::childOptions(GeographicLevel::City, $this->form->birth_department_id, $this->form->birth_municipality_id);
    }

    /**
     * Países activos para residencia/constitución, nacionalidad y cuenta en el exterior: una sola
     * lista que une (+) las tres para no perder ninguno de los guardados aunque esté inactivo.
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
     * Listas del formato desde Características (solo opciones activas), indexadas por el nombre
     * corto que usa la vista: occupation, education_level, protection_group, tax_regime,
     * company_type y relationship.
     *
     * @return array<string, array<string, string>>
     */
    #[Computed]
    public function formOptions(): array
    {
        return collect([
            'occupation' => ProviderVersion::OCCUPATION_CHARACTERISTIC_CODE,
            'education_level' => ProviderVersion::EDUCATION_LEVEL_CHARACTERISTIC_CODE,
            'protection_group' => ProviderVersion::PROTECTION_GROUP_CHARACTERISTIC_CODE,
            'tax_regime' => ProviderVersion::TAX_REGIME_CHARACTERISTIC_CODE,
            'company_type' => ProviderVersion::COMPANY_TYPE_CHARACTERISTIC_CODE,
            'relationship' => ProviderVersion::RELATIONSHIP_CHARACTERISTIC_CODE,
        ])->map(fn (string $code) => CharacteristicOption::forCharacteristicCode($code)->all())->all();
    }

    /** Llena los textos de los buscadores CIIU con las actividades guardadas en la versión. */
    protected function fillActivitySearches(ProviderVersion $version): void
    {
        $this->activitySearch = (string) $version->economicActivity?->label();
        $this->employerActivitySearch = (string) $version->employerEconomicActivity?->label();

        // Un Borrador con una descripción escrita antes del 2026-12-10 muestra la del CIIU (la que se guardará).
        if ($version->economicActivity !== null) {
            $this->form->economic_activity_description = $version->economicActivity->description;
        }
    }

    /**
     * CIIU que coinciden con el texto: solo activos, más el ya guardado en la versión ($keepId); máximo 15.
     *
     * @return array<int, string>
     */
    private function searchActivities(string $term, ?int $keepId = null): array
    {
        $term = trim($term);

        return EconomicActivity::query()->selectable($keepId)
            ->when($term !== '', fn ($query) => $query->search($term))
            ->orderBy('code')->limit(15)->get()
            ->mapWithKeys(fn (EconomicActivity $activity) => [$activity->id => $activity->label()])
            ->all();
    }
}
