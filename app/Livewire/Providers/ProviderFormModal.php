<?php

declare(strict_types=1);

namespace App\Livewire\Providers;

use App\Actions\Providers\ProviderWorkflow;
use App\Actions\Providers\SaveProviderVersion;
use App\Enums\GeographicLevel;
use App\Enums\IdentityDocumentType;
use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Livewire\Forms\ProviderForm;
use App\Models\CharacteristicOption;
use App\Models\EconomicActivity;
use App\Models\GeographicLocation;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * Modal del formato FO-300-01: registra un proveedor nuevo o edita el Borrador abierto.
 *
 * Lo comparten las pantallas de proveedores de cada proceso (tipo fijado en $scope). Al
 * registrar, si la identificación ya existe ofrece "Vincular a mi proceso" para reutilizar
 * el formulario vigente en lugar de duplicar al tercero.
 *
 * Eventos que escucha: open-provider-create y open-provider-edit (linkageId).
 * Eventos que emite: provider-saved (refresca listado/detalle) y open-provider-basic-edit (deriva
 * la edición de un proveedor básico a ProviderBasicModal). Autoriza con ProviderLinkagePolicy:
 * create (por scope), update (Borrador), startUpdate (actualización anual) y updateBasic.
 *
 * @property-read Provider|null $existingProvider
 */
final class ProviderFormModal extends Component
{
    use ManagesModal, Notifies;

    /** Máximo de actividades CIIU sugeridas en el buscador. */
    private const ACTIVITY_RESULTS_LIMIT = 15;

    // Valor de ProviderScope de la pantalla que incluye el modal; lo fija el servidor en mount().
    #[Locked]
    public string $scope;

    public ProviderForm $form;

    // Proveedor ya registrado con la identificación digitada (solo al registrar uno nuevo).
    #[Locked]
    public ?int $existingProviderId = null;

    // Proveedor aprobado sin Borrador: el modal pide confirmar la apertura de su actualización.
    #[Locked]
    public ?int $updateLinkageId = null;

    // Criterio de evaluación FO-400-37 de la vinculación: solo al registrar (o vincular) un proveedor administrativo.
    // Después se cambia en "Condiciones" del detalle.
    public int|string|null $evaluationCriterionId = null;

    // Segmento comercial de la vinculación (obligatorio desde Comercial, al registrar, vincular o editar el Borrador;
    // decisión del 2026-12-09). También se cambia en "Condiciones" del detalle.
    public ?string $commercialSegment = null;

    // Segmento ya guardado: se acepta aunque su opción se haya inactivado.
    #[Locked]
    public ?string $savedSegment = null;

    // Textos de los buscadores CIIU; el id elegido vive en el formulario.
    public string $activitySearch = '';

    public string $employerActivitySearch = '';

    /** Errores de la vinculación que se muestran en los campos propios del modal (fuera del formulario). */
    private const LINKAGE_ERROR_FIELDS = [
        'evaluation_criterion_id' => 'evaluationCriterionId',
        'commercial_segment' => 'commercialSegment',
    ];

    /** Recibe el scope de la pantalla; ProviderScope::from() rechaza valores desconocidos. */
    public function mount(string $scope): void
    {
        $this->scope = ProviderScope::from($scope)->value;
    }

    /**
     * Abre el registro de un proveedor nuevo (autoriza create del scope). Valores iniciales: los
     * cinco contactos vacíos y Colombia como país de residencia o constitución.
     */
    #[On('open-provider-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', [ProviderLinkage::class, $this->scopeEnum()]);

        $this->openModal();
        $this->form->contacts = ProviderForm::emptyContacts();
        $this->form->country_id = (string) GeographicLocation::colombiaId();
    }

    /**
     * Decide qué abrir para "Editar", en este orden:
     * 1. Proveedor básico (updateBasic) → emite open-provider-basic-edit y no abre este modal.
     * 2. Sin permiso de editar pero con startUpdate (versión aprobada, sin Borrador y sin versión
     *    en el año) → abre la confirmación de "Abrir actualización".
     * 3. Si no, exige update (Borrador abierto) y carga el formulario.
     */
    #[On('open-provider-edit')]
    public function openEdit(int $linkageId): void
    {
        $linkage = $this->findLinkage($linkageId);

        // Proveedor básico (sin FO-300-01): se edita en el modal del registro básico.
        if (Gate::allows('updateBasic', $linkage)) {
            $this->dispatch('open-provider-basic-edit', linkageId: $linkage->id);

            return;
        }

        // Un proveedor aprobado no se edita directamente: se ofrece abrir su actualización.
        if (Gate::denies('update', $linkage) && Gate::allows('startUpdate', $linkage)) {
            $this->openModal();
            $this->updateLinkageId = $linkage->id;

            return;
        }

        Gate::authorize('update', $linkage);

        // El modal se abre (y resetea) antes de poblar el formulario (lección #3).
        $this->openModal();
        $this->fillDraft($linkage);
    }

    /**
     * Crea la versión de actualización en Borrador (ProviderWorkflow::startUpdate copia la vigente
     * sin firmas ni cifras financieras) y carga el formulario para editarla. Autoriza startUpdate;
     * si el flujo lo rechaza (ej. ya hay versión en el año) muestra el error y cierra. Emite provider-saved.
     */
    public function startUpdate(ProviderWorkflow $workflow): void
    {
        $linkage = $this->findLinkage((int) $this->updateLinkageId);
        Gate::authorize('startUpdate', $linkage);

        try {
            $draft = $workflow->startUpdate($linkage->provider);
        } catch (ValidationException $exception) {
            $this->toastError(collect($exception->errors())->flatten()->first());
            $this->closeModal();

            return;
        }

        $this->updateLinkageId = null;
        $this->fillDraft($this->findLinkage($linkage->id));
        $this->dispatch('provider-saved');
        $this->toastSuccess("Actualización abierta: versión {$draft->number} en Borrador.");
    }

    /**
     * Carga en el formulario el Borrador abierto del proveedor. Desde Comercial también trae el
     * segmento de la vinculación comercial (y lo guarda como aceptado aunque se inactive) y llena
     * los textos de los buscadores CIIU con la actividad guardada.
     */
    private function fillDraft(ProviderLinkage $linkage): void
    {
        $version = $linkage->provider->openVersion()
            ->with(['provider', 'contacts', 'economicActivity', 'employerEconomicActivity'])->firstOrFail();
        $this->form->setVersion($version);

        if ($this->asksSegment()) {
            $this->savedSegment = $this->commercialSegment = $linkage->provider->linkages()
                ->where('scope', ProviderScope::Commercial)->value('commercial_segment');
        }

        $this->activitySearch = (string) $version->economicActivity?->label();
        $this->employerActivitySearch = (string) $version->employerEconomicActivity?->label();

        // Un Borrador con una descripción escrita antes de este cambio muestra la del CIIU (la que se guardará).
        if ($version->economicActivity !== null) {
            $this->form->economic_activity_description = $version->economicActivity->description;
        }
    }

    /** Limpia formulario, campos propios del modal (criterio, segmento, buscadores) y errores. */
    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->reset('existingProviderId', 'updateLinkageId', 'activitySearch', 'employerActivitySearch', 'evaluationCriterionId', 'commercialSegment', 'savedSegment');
        $this->resetErrorBag();
    }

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
     * Detecta si la identificación ya es de un proveedor (solo al registrar): guarda su id para
     * ofrecer "Vincular a mi proceso". Coincidencia exacta sin espacios alrededor; los
     * proveedores eliminados no aparecen (scope de SoftDeletes).
     */
    public function updatedFormIdentification(): void
    {
        if ($this->form->version !== null) {
            return;
        }

        $identification = trim($this->form->identification);
        $this->existingProviderId = $identification === ''
            ? null
            : Provider::where('identification', $identification)->value('id');
    }

    /** Proveedor existente con sus vinculaciones, para el aviso de "Vincular a mi proceso". */
    #[Computed]
    public function existingProvider(): ?Provider
    {
        return $this->existingProviderId
            ? Provider::with('linkages')->find($this->existingProviderId)
            : null;
    }

    /**
     * El proveedor existente ya tiene una vinculación vigente con este proceso: cualquier estado
     * salvo Rechazada (Pendiente, Activa o Inactiva) impide volver a vincularlo.
     */
    #[Computed]
    public function alreadyLinked(): bool
    {
        return (bool) $this->existingProvider?->linkages
            ->contains(fn (ProviderLinkage $linkage) => $linkage->scope === $this->scopeEnum() && $linkage->status !== ProviderLinkageStatus::Rejected);
    }

    /**
     * Vincula el proveedor existente a este proceso (ProviderWorkflow::link, con criterio en
     * Administrativo y segmento en Comercial) y navega a su detalle. Autoriza create del scope.
     * En Administrativo queda Activa de inmediato; en Comercial queda Pendiente y, si no hay
     * versión en trámite ni versión en el año, se abre una actualización en Borrador. Errores de
     * criterio/segmento van a sus campos; los demás, a la identificación.
     */
    public function linkExisting(ProviderWorkflow $workflow): void
    {
        Gate::authorize('create', [ProviderLinkage::class, $this->scopeEnum()]);

        $provider = Provider::findOrFail($this->existingProviderId);

        try {
            $linkage = $workflow->link($provider, $this->scopeEnum(), $this->evaluationCriterionId, $this->commercialSegment);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError(self::LINKAGE_ERROR_FIELDS[$field] ?? 'form.identification', $messages[0]);
            }

            return;
        }

        $this->toastSuccess("Proveedor vinculado como {$this->scopeEnum()->label()}: complete y envíe la actualización.");
        $this->redirectRoute("{$this->scopeEnum()->module()}.show", ['linkage' => $linkage->id], navigate: true);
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
     * Sugerencias del buscador CIIU del proveedor (máximo ACTIVITY_RESULTS_LIMIT).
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

    /** El registro de este proceso pide el criterio de evaluación FO-400-37 (solo al crear). */
    #[Computed]
    public function asksCriterion(): bool
    {
        return $this->form->version === null && EvaluationCriterion::requiredFor($this->scopeEnum());
    }

    /**
     * Criterios FO-400-37 activos; vacío cuando no se pide el criterio.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function criterionOptions(): array
    {
        return $this->asksCriterion() ? EvaluationCriterion::options() : [];
    }

    /** Desde Comercial se pide el segmento comercial (registrar, vincular y editar el Borrador). */
    #[Computed]
    public function asksSegment(): bool
    {
        return $this->scopeEnum() === ProviderScope::Commercial;
    }

    /**
     * Segmentos comerciales activos más el ya guardado; vacío fuera de Comercial.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function segmentOptions(): array
    {
        return $this->asksSegment() ? ProviderLinkage::segmentOptions($this->savedSegment) : [];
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
    public function characteristicOptions(): array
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

    /**
     * Guarda con SaveProviderVersion (calcula PEP y riesgo). Editar exige update de la vinculación
     * de este scope; registrar exige create del scope. Un proveedor nuevo queda en Borrador y se
     * navega a su detalle (para accionistas, familiares PEP y anexos); una edición emite
     * provider-saved y cierra. Los errores de criterio/segmento se muestran en los campos del modal.
     */
    public function save(SaveProviderVersion $action): void
    {
        $version = $this->form->version;
        $linkage = $version ? $this->linkageOf($version) : null;
        $linkage ? Gate::authorize('update', $linkage) : Gate::authorize('create', [ProviderLinkage::class, $this->scopeEnum()]);

        $payload = $this->form->payload();

        try {
            $saved = $action->execute($payload['data'], $payload['contacts'], $this->scopeEnum(), $version, $this->evaluationCriterionId, $this->commercialSegment);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError(self::LINKAGE_ERROR_FIELDS[$field] ?? "form.{$field}", $messages[0]);
            }

            return;
        } catch (QueryException $e) {
            Log::error('providers.save_failed', ['version' => $version?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar el proveedor. Inténtalo de nuevo.');

            return;
        }

        if ($version === null) {
            // Proveedor nuevo: se abre su detalle para cargar accionistas, familiares PEP y anexos.
            $this->toastSuccess('Proveedor registrado en Borrador');
            $this->redirectRoute("{$this->scopeEnum()->module()}.show", ['linkage' => $this->linkageOf($saved)->id], navigate: true);

            return;
        }

        $this->dispatch('provider-saved');
        $this->toastSuccess('Borrador actualizado');
        $this->closeModal();
    }

    /** Vista del modal del FO-300-01. */
    public function render(): View
    {
        return view('livewire.providers.provider-form-modal');
    }

    /** Scope de la pantalla como enum. */
    private function scopeEnum(): ProviderScope
    {
        return ProviderScope::from($this->scope);
    }

    /** Vinculación de este proceso; nunca la de otro tipo. */
    private function findLinkage(int $linkageId): ProviderLinkage
    {
        return ProviderLinkage::query()->with('provider')->where('scope', $this->scopeEnum())->findOrFail($linkageId);
    }

    /** Vinculación de este proceso del proveedor de la versión (falla si no existe). */
    private function linkageOf(ProviderVersion $version): ProviderLinkage
    {
        return ProviderLinkage::query()->with('provider')
            ->where('provider_id', $version->provider_id)->where('scope', $this->scopeEnum())->firstOrFail();
    }

    /**
     * CIIU que coinciden con el texto: solo activos, más el ya guardado en la versión ($keepId).
     *
     * @return array<int, string>
     */
    private function searchActivities(string $term, ?int $keepId = null): array
    {
        $term = trim($term);

        return EconomicActivity::query()->selectable($keepId)
            ->when($term !== '', fn ($query) => $query->search($term))
            ->orderBy('code')->limit(self::ACTIVITY_RESULTS_LIMIT)->get()
            ->mapWithKeys(fn (EconomicActivity $activity) => [$activity->id => $activity->label()])
            ->all();
    }
}
