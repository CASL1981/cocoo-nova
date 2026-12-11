<?php

declare(strict_types=1);

namespace App\Livewire\Providers;

use App\Actions\Providers\ManageProviderVersionLines;
use App\Actions\Providers\ProviderWorkflow;
use App\Enums\ProviderScope;
use App\Enums\ProviderVersionStatus;
use App\Livewire\Concerns\Notifies;
use App\Livewire\Concerns\SignsElectronically;
use App\Livewire\Forms\ProviderDocumentForm;
use App\Livewire\Forms\ProviderLinkageTermsForm;
use App\Livewire\Forms\ProviderPepRelativeForm;
use App\Livewire\Forms\ProviderShareholderForm;
use App\Models\CharacteristicOption;
use App\Models\Process;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use App\Models\ProviderVersionDocument;
use App\Models\User;
use App\Settings\CompanySettings;
use App\Support\ProviderApprovalRules;
use App\Support\ProviderVersionPdf;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;
use Modules\Administrative\App\Models\EvaluationCriterion;
use Modules\Administrative\App\Models\Reevaluation;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Detalle de un proveedor desde la vinculación de un proceso.
 *
 * Muestra la versión en trámite (o la vigente, o la última rechazada) del formato FO-300-01 con
 * sus líneas (accionistas, familiares PEP y anexos) y el panel de revisión con las firmas. Los
 * años del formato aparecen como cajas: al elegir una se consulta la versión de ese año (solo
 * lectura, con su PDF). Lo extienden las páginas SFC de cada módulo, que fijan scope().
 *
 * Eventos: escucha provider-saved (refresca todo) y emite open-provider-edit hacia
 * ProviderFormModal. Cada acción autoriza con ProviderLinkagePolicy sobre la vinculación; los
 * pasos que firman (signatureActions) además exigen la contraseña con SignsElectronically
 * (openSignature → confirmSignature → acción, que llama a ensureSignatureConfirmed()).
 *
 * @property-read ProviderLinkage $freshLinkage
 * @property-read ProviderVersion|null $defaultVersion
 * @property-read ProviderVersion|null $version
 * @property-read Collection<int, ProviderVersion> $versions
 * @property-read list<array{year: int, version: ProviderVersion|null, date: ?string}> $years
 * @property-read bool $viewingDefault
 * @property-read bool $canViewSensitive
 */
abstract class ProviderShow extends Component
{
    use Notifies, SignsElectronically, WithFileUploads;

    // Vinculación de la ruta; bloqueada para que el cliente no la cambie. Para datos actuales se usa freshLinkage.
    #[Locked]
    public ProviderLinkage $linkage;

    public ProviderShareholderForm $shareholderForm;

    public ProviderPepRelativeForm $relativeForm;

    public ProviderDocumentForm $documentForm;

    public ProviderLinkageTermsForm $termsForm;

    // Observaciones de la firma (verificar, cumplimiento, aprobar) o motivo del rechazo.
    public string $reviewNotes = '';

    // Fecha de consulta en listas restrictivas (Y-m-d), obligatoria para verificar (2026-12-10).
    public string $restrictiveListsCheckedOn = '';

    // Registro de la firma física de Gerencia (PEP): modal con la fecha en que firmó.
    public bool $showManagementApproval = false;

    public string $managementSignedOn = '';

    // Modal de condiciones del proceso.
    public bool $showTerms = false;

    // Versión elegida en las cajas por año (null = la versión de trabajo). Se valida al consultarla.
    public ?int $selectedVersionId = null;

    /** Tipo de proveedor que gestiona la pantalla. */
    abstract protected function scope(): ProviderScope;

    /**
     * Abre el detalle: 404 si la vinculación es de otro tipo de proveedor y autoriza view (permiso
     * read del scope). Sin versión de trabajo selecciona la versión de número más alto.
     */
    public function mount(ProviderLinkage $linkage): void
    {
        // Cada módulo solo abre las vinculaciones de su propio tipo.
        abort_unless($linkage->scope === $this->scope(), 404);
        Gate::authorize('view', $linkage);

        $this->linkage = $linkage;

        // Sin formato de trabajo (proveedor básico con histórico): abre el año más reciente en solo lectura.
        if ($this->defaultVersion === null) {
            $this->selectedVersionId = $this->versions->first()?->id;
        }
    }

    /** Tipo de proveedor para la vista común. */
    public function providerScope(): ProviderScope
    {
        return $this->scope();
    }

    /**
     * Vinculación con el proveedor, su versión en trámite y la vigente (se recarga tras cada acción).
     * Incluye eliminadas para poder ver el detalle de una vinculación eliminada.
     */
    #[Computed]
    public function freshLinkage(): ProviderLinkage
    {
        return ProviderLinkage::withTrashed()->with([
            'provider.openVersion', 'provider.currentVersion', 'provider.latestVersion', 'provider.linkages',
            'provider.municipality.parent', 'provider.legacyUpdates', 'evaluationCriterion', 'rejecter',
        ])->findOrFail($this->linkage->id);
    }

    /**
     * Versión de trabajo: la que se firma (en trámite, o la vigente si una vinculación espera), si no
     * la vigente y, sin vigente, la última si fue rechazada (muestra su motivo y se corrige). Un
     * proveedor básico con formatos de años anteriores (histórico cargado) no tiene versión de
     * trabajo: se ven sus datos básicos y los años se consultan en "Ver años".
     * Prioridad: reviewVersion() → currentVersion → última versión si está Rechazada → null.
     */
    #[Computed]
    public function defaultVersion(): ?ProviderVersion
    {
        $provider = $this->freshLinkage->provider;
        $rejected = $provider->latestVersion?->status === ProviderVersionStatus::Rejected ? $provider->latestVersion : null;

        return $provider->reviewVersion() ?? $provider->currentVersion ?? $rejected;
    }

    /** Se consulta la versión de trabajo (no la de otro año): solo en ella se edita y se firma. */
    #[Computed]
    public function viewingDefault(): bool
    {
        return $this->selectedVersionId === null || $this->selectedVersionId === $this->defaultVersion?->id;
    }

    /**
     * Versión que se muestra: la elegida en las cajas por año o la de trabajo, con todas las
     * relaciones que pinta la vista (carga explícita: la carga diferida está prohibida).
     */
    #[Computed]
    public function version(): ?ProviderVersion
    {
        $version = $this->viewingDefault
            ? $this->defaultVersion
            : $this->freshLinkage->provider->versions()->find($this->selectedVersionId);

        return $version?->load([
            'contacts', 'shareholders', 'pepRelatives', 'documents.uploader:id,name,lastname', 'approvals.user:id,name,lastname', 'signatures',
            'department', 'municipality', 'country', 'nationality', 'birthDepartment', 'birthMunicipality', 'foreignAccountCountry',
            'economicActivity', 'employerEconomicActivity', 'submitter:id,name,lastname', 'verifier:id,name,lastname',
            'complianceOfficer:id,name,lastname', 'rejecter:id,name,lastname', 'managementSigner:id,name,lastname',
        ]);
    }

    /**
     * Todas las versiones del proveedor, de la más reciente (número mayor) a la más antigua, solo
     * con las columnas que necesitan las cajas por año.
     *
     * @return Collection<int, ProviderVersion>
     */
    #[Computed]
    public function versions(): Collection
    {
        return $this->freshLinkage->provider->versions()->orderByDesc('number')
            ->get(['id', 'provider_id', 'number', 'request_type', 'status', 'risk_level', 'is_pep', 'created_at', 'approved_at', 'rejected_at']);
    }

    /**
     * Cajas por año, de la más reciente a la más antigua: una por versión del formato y una
     * informativa por cada actualización del sistema anterior (sin formato digital).
     *
     * Cálculo: el año de una versión es el de su creación y su fecha es la de aprobación, o de
     * rechazo, o de creación (la primera que exista). Un año histórico (provider_legacy_updates)
     * solo se agrega si ninguna versión cae en ese año. Ej.: versiones de 2026 (V3) y 2025 (V2) más
     * históricos 2025 y 2024 → cajas 2026 (V3), 2025 (V2), 2024 (sin formato).
     *
     * @return list<array{year: int, version: ProviderVersion|null, date: ?string}>
     */
    #[Computed]
    public function years(): array
    {
        $boxes = [];

        foreach ($this->versions as $version) {
            $boxes[] = [
                'year' => $version->created_at->year,
                'version' => $version,
                'date' => ($version->approved_at ?? $version->rejected_at ?? $version->created_at)->format('Y/m/d'),
            ];
        }

        $versionYears = array_column($boxes, 'year');

        foreach ($this->freshLinkage->provider->legacyUpdates as $update) {
            if (! in_array($update->year, $versionYears, true)) {
                $boxes[] = ['year' => $update->year, 'version' => null, 'date' => $update->updated_on?->format('Y/m/d')];
            }
        }

        // Año descendente; en un mismo año (datos anteriores a la regla anual), la versión más reciente primero.
        usort($boxes, fn (array $a, array $b): int => [$b['year'], $b['version']->number ?? 0] <=> [$a['year'], $a['version']->number ?? 0]);

        return $boxes;
    }

    /**
     * Consulta el formato de un año (cajas por año). Solo acepta versiones de este proveedor; un
     * id ajeno vuelve a la versión de trabajo.
     */
    public function selectVersion(int $versionId): void
    {
        $exists = $this->freshLinkage->provider->versions()->whereKey($versionId)->exists();
        $this->selectedVersionId = $exists ? $versionId : null;
        $this->refreshAll();
    }

    /** Vuelve a la versión de trabajo. */
    public function showDefaultVersion(): void
    {
        $this->selectedVersionId = null;
        $this->refreshAll();
    }

    /** El usuario puede ver los datos sensibles (información financiera, PEP, grupo de protección): Policy viewSensitive. */
    #[Computed]
    public function canViewSensitive(): bool
    {
        return Gate::allows('viewSensitive', $this->freshLinkage);
    }

    /** El usuario puede modificar las líneas: consulta la versión de trabajo, está en Borrador y tiene permiso de editar. */
    #[Computed]
    public function canEditDraft(): bool
    {
        return $this->viewingDefault && Gate::allows('update', $this->freshLinkage);
    }

    /**
     * Firmas pendientes por proceso, con el proceso que debe aprobar cada una y quiénes pueden
     * firmar hoy (director y reemplazos). Sin firmantes, la pantalla avisa que falta configurarlo.
     * Solo en la versión de trabajo, abierta o Aprobada (vinculación nueva sobre la vigente).
     * La llave es la etiqueta del proceso ("Administrativo", "Comercial" o "de Gerencia (PEP)").
     *
     * @return array<string, array{process: string, approvers: list<string>}>
     */
    #[Computed]
    public function pendingApprovals(): array
    {
        $version = $this->version;
        $signable = $version !== null && $this->viewingDefault
            && ($version->status->isOpen() || $version->status === ProviderVersionStatus::Approved);

        if (! $signable) {
            return [];
        }

        $rules = app(ProviderApprovalRules::class);

        $processes = collect($rules->pendingScopes($version))
            ->mapWithKeys(fn (ProviderScope $scope) => [$scope->label() => $rules->approverProcessName($version, $scope)]);

        // PEP con la Gerencia aprobando en el sistema: también espera esa firma.
        if ($rules->requiresManagementInSystem($version) && ! $version->hasManagementApproval() && $version->status->isOpen()) {
            $processes->put('de Gerencia (PEP)', Process::GENERAL_MANAGEMENT);
        }

        return $processes
            ->map(fn (string $process): array => ['process' => $process, 'approvers' => $rules->approverNames($process)])
            ->all();
    }

    /** La Gerencia aprueba en físico: su firma se muestra como registro informativo. */
    #[Computed]
    public function managementInPhysical(): bool
    {
        $version = $this->version;

        return $version !== null && $version->is_pep && ! app(ProviderApprovalRules::class)->requiresManagementInSystem($version);
    }

    /**
     * Oficiales de cumplimiento configurados, principal y suplente (para informar a quién le corresponde).
     * Ej.: "Ana Pérez o su suplente Luis Gómez"; con uno solo, su nombre; sin ninguno, null.
     */
    #[Computed]
    public function complianceOfficerName(): ?string
    {
        $settings = app(CompanySettings::class);
        $names = User::query()->whereKey($settings->complianceOfficerIds())->get(['id', 'name', 'lastname'])->keyBy('id');

        $principal = $settings->compliance_officer_id ? $names->get($settings->compliance_officer_id)?->fullName() : null;
        $alternate = $settings->compliance_alternate_officer_id ? $names->get($settings->compliance_alternate_officer_id)?->fullName() : null;

        return match (true) {
            $principal !== null && $alternate !== null => "{$principal} o su suplente {$alternate}",
            default => $principal ?? $alternate,
        };
    }

    /**
     * Listas de Características usadas en las líneas y las condiciones (opciones activas; en condición y plazo de
     * pago se agrega la ya guardada en la vinculación aunque se haya inactivado, para que el select la muestre).
     *
     * @return array<string, array<string, string>>
     */
    #[Computed]
    public function characteristicOptions(): array
    {
        $linkage = $this->freshLinkage;
        $saved = ['payment_condition' => $linkage->payment_condition, 'payment_term' => $linkage->payment_term];

        return collect([
            'relationship' => ProviderVersion::RELATIONSHIP_CHARACTERISTIC_CODE,
            'payment_condition' => ProviderLinkage::PAYMENT_CONDITION_CHARACTERISTIC_CODE,
            'payment_term' => ProviderLinkage::PAYMENT_TERM_CHARACTERISTIC_CODE,
            'document_type' => ProviderVersionDocument::TYPE_CHARACTERISTIC_CODE,
        ])->map(function (string $code, string $key) use ($saved): array {
            $options = CharacteristicOption::forCharacteristicCode($code)->all();
            $keep = $saved[$key] ?? null;

            return $keep !== null && $keep !== '' && ! array_key_exists($keep, $options) ? [$keep => $keep, ...$options] : $options;
        })->all();
    }

    /**
     * Criterios de evaluación FO-400-37 para las condiciones de la vinculación administrativa (activos más el guardado).
     *
     * @return array<int, string>
     */
    #[Computed]
    public function criterionOptions(): array
    {
        return EvaluationCriterion::requiredFor($this->freshLinkage->scope)
            ? EvaluationCriterion::options($this->freshLinkage->evaluation_criterion_id)
            : [];
    }

    /** Última reevaluación FO-400-38 de la vinculación, por año (solo informa; Administrativo, proveedores de impacto alto). */
    #[Computed]
    public function latestReevaluation(): ?Reevaluation
    {
        return EvaluationCriterion::requiredFor($this->freshLinkage->scope)
            ? Reevaluation::query()->where('provider_linkage_id', $this->freshLinkage->id)->orderByDesc('year')->first()
            : null;
    }

    /** Escucha provider-saved (modales): descarta las propiedades computadas para recargar. */
    #[On('provider-saved')]
    public function refreshProvider(): void
    {
        $this->refreshAll();
    }

    // ── Flujo de revisión ────────────────────────────────────────────────────────

    /** Autoriza update (Borrador) y emite open-provider-edit para abrir ProviderFormModal. */
    public function editDraft(): void
    {
        Gate::authorize('update', $this->freshLinkage);
        $this->dispatch('open-provider-edit', linkageId: $this->linkage->id);
    }

    /**
     * Pasos del FO-300-01 que se firman con contraseña (SignsElectronically): lista blanca de
     * métodos que openSignature() acepta. Rechazar, devolver y corregir no se firman.
     *
     * @return array<string, array{label: string, warning?: string}>
     */
    protected function signatureActions(): array
    {
        return [
            'submit' => ['label' => 'Envío a verificación', 'warning' => 'El borrador no podrá editarse mientras esté en revisión.'],
            'verify' => ['label' => 'Verificación de la información'],
            'certifyCompliance' => ['label' => 'Visto bueno del oficial de cumplimiento'],
            'addComplianceObservation' => ['label' => 'Observación del oficial de cumplimiento'],
            'approve' => ['label' => 'Aprobación de la vinculación'],
            'approveAsManagement' => ['label' => 'Aprobación de Gerencia'],
        ];
    }

    /** Envía el Borrador a verificación (Policy submit + firma). ProviderWorkflow valida lo obligatorio. */
    public function submit(ProviderWorkflow $workflow): void
    {
        Gate::authorize('submit', $this->freshLinkage);
        $this->ensureSignatureConfirmed();
        $this->runWorkflow(fn () => $workflow->submit($this->openVersion(), $this->actor()), 'Versión enviada a verificación');
    }

    /**
     * Botón Verificar: valida primero la fecha de consulta en listas restrictivas (obligatoria y no futura) y
     * solo entonces abre la firma, para no pedir la contraseña con un dato que falta.
     */
    public function startVerification(): void
    {
        Gate::authorize('verify', $this->freshLinkage);
        $this->resetErrorBag('restrictiveListsCheckedOn');
        ProviderWorkflow::restrictiveListsDate($this->restrictiveListsCheckedOn);
        $this->openSignature('verify');
    }

    /**
     * Firma de verificación (Policy verify: permiso process + cargo verificador + firma). Pasa a
     * Cumplimiento si es PEP o a En aprobación si no. Guarda la fecha de consulta en listas restrictivas.
     */
    public function verify(ProviderWorkflow $workflow): void
    {
        Gate::authorize('verify', $this->freshLinkage);
        $this->ensureSignatureConfirmed();
        $this->runWorkflow(fn () => $workflow->verify($this->openVersion(), $this->actor(), $this->notes(), $this->restrictiveListsCheckedOn), 'Información verificada');
    }

    /** Visto bueno del oficial de cumplimiento a un PEP (Policy certifyCompliance + firma). */
    public function certifyCompliance(ProviderWorkflow $workflow): void
    {
        Gate::authorize('certifyCompliance', $this->freshLinkage);
        $this->ensureSignatureConfirmed();
        $this->runWorkflow(fn () => $workflow->certifyCompliance($this->openVersion(), $this->actor(), $this->notes()), 'Revisión de cumplimiento registrada');
    }

    /**
     * Firma de aprobación (Policy approve + firma): aprueba de una vez todas las vinculaciones
     * pendientes que el usuario puede aprobar y las lista en el aviso (ej. "Aprobado: Administrativo").
     */
    public function approve(ProviderWorkflow $workflow): void
    {
        Gate::authorize('approve', $this->freshLinkage);
        $this->ensureSignatureConfirmed();
        $this->runWorkflow(function () use ($workflow): void {
            $scopes = $workflow->approve($this->reviewVersion(), $this->actor(), $this->notes());
            $this->toastSuccess('Aprobado: '.collect($scopes)->map(fn (ProviderScope $scope) => $scope->label())->join(', '));
        });
    }

    /**
     * Observación del oficial de cumplimiento a un proveedor que no es PEP (Policy + firma).
     * La observación es obligatoria (5 a 2000 caracteres) y no cambia el estado.
     */
    public function addComplianceObservation(ProviderWorkflow $workflow): void
    {
        Gate::authorize('addComplianceObservation', $this->freshLinkage);
        $this->ensureSignatureConfirmed();

        $this->validate(['reviewNotes' => ['required', 'string', 'min:5', 'max:2000']], [], ['reviewNotes' => 'observación']);

        $this->runWorkflow(fn () => $workflow->addComplianceObservation($this->openVersion(), $this->actor(), trim($this->reviewNotes)), 'Observación de cumplimiento registrada');
    }

    /** Aprobación de Gerencia en el sistema (PEP con el modo "en el sistema"); Policy + firma. */
    public function approveAsManagement(ProviderWorkflow $workflow): void
    {
        Gate::authorize('approveAsManagement', $this->freshLinkage);
        $this->ensureSignatureConfirmed();
        $this->runWorkflow(fn () => $workflow->approveAsManagement($this->openVersion(), $this->actor(), $this->notes()), 'Aprobado por Gerencia');
    }

    /** Abre el modal de la firma física de Gerencia con la fecha de hoy por defecto. */
    public function openManagementApproval(): void
    {
        Gate::authorize('registerManagementApproval', $this->freshLinkage);
        $this->resetValidation('managementSignedOn');
        $this->managementSignedOn = today()->toDateString();
        $this->showManagementApproval = true;
    }

    /**
     * Registra la firma física de Gerencia (informativa; no cambia el estado de la versión).
     * Autoriza registerManagementApproval (permiso process); fecha obligatoria y no futura; se
     * aplica a la versión en trámite o, si no hay, a la vigente. No usa firma electrónica.
     */
    public function registerManagementApproval(ProviderWorkflow $workflow): void
    {
        Gate::authorize('registerManagementApproval', $this->freshLinkage);

        $this->validate(['managementSignedOn' => ['required', 'date', 'before_or_equal:today']], [], ['managementSignedOn' => 'fecha de la firma']);

        $provider = $this->freshLinkage->provider;
        $version = $provider->openVersion ?? $provider->currentVersion
            ?? throw ValidationException::withMessages(['version' => 'El proveedor no tiene un formato para registrar.']);

        $this->runWorkflow(function () use ($workflow, $version): void {
            $workflow->registerPhysicalManagementApproval($version, $this->actor(), $this->managementSignedOn, $this->notes());
            $this->showManagementApproval = false;
        }, 'Firma física de Gerencia registrada');
    }

    /**
     * Rechaza la versión en revisión (Policy reject según la etapa). El motivo es obligatorio
     * (5 a 2000 caracteres) y se conserva al corregir. No pide firma electrónica.
     */
    public function reject(ProviderWorkflow $workflow): void
    {
        Gate::authorize('reject', $this->freshLinkage);

        $this->validate(['reviewNotes' => ['required', 'string', 'min:5', 'max:2000']], [], ['reviewNotes' => 'motivo del rechazo']);

        $this->runWorkflow(fn () => $workflow->reject($this->reviewVersion(), $this->actor(), trim($this->reviewNotes)), 'Rechazado');
    }

    /** Devuelve a Borrador la versión en revisión (Policy returnToDraft: permiso reverse); anula sus firmas. */
    public function returnToDraft(ProviderWorkflow $workflow): void
    {
        Gate::authorize('returnToDraft', $this->freshLinkage);
        $this->runWorkflow(fn () => $workflow->returnToDraft($this->openVersion()), 'Versión devuelta a Borrador');
    }

    /**
     * Abre la actualización anual (o el primer FO-300-01 de un proveedor básico). Policy
     * startUpdate (permiso create, sin versión abierta ni versión en el año); vuelve a la versión de trabajo.
     */
    public function startUpdate(ProviderWorkflow $workflow): void
    {
        Gate::authorize('startUpdate', $this->freshLinkage);
        $this->selectedVersionId = null;
        $this->runWorkflow(fn () => $workflow->startUpdate($this->freshLinkage->provider), 'FO-300-01 abierto en Borrador');
    }

    /**
     * Reabre en Borrador el FO-300-01 rechazado para corregirlo y volver a enviarlo (Policy
     * correctRejected: permiso reverse). Mismo número de versión; sus firmas se descartan.
     */
    public function correctRejected(ProviderWorkflow $workflow): void
    {
        Gate::authorize('correctRejected', $this->freshLinkage);
        $this->selectedVersionId = null;

        $version = $this->freshLinkage->provider->latestVersion
            ?? throw ValidationException::withMessages(['version' => 'El proveedor no tiene versiones.']);

        $this->runWorkflow(fn () => $workflow->correctRejected($version), 'FO-300-01 reabierto en Borrador para corregirlo');
    }

    // ── Condiciones del proceso ──────────────────────────────────────────────────

    /** Abre el modal de condiciones (Policy updateTerms); se abre antes de poblar el formulario. */
    public function openTerms(): void
    {
        Gate::authorize('updateTerms', $this->freshLinkage);
        $this->termsForm->reset();
        $this->resetErrorBag();
        $this->showTerms = true;
        $this->termsForm->setLinkage($this->freshLinkage);
    }

    /**
     * Guarda segmento, condición y plazo de pago y criterio de la vinculación (Policy updateTerms).
     * Se escribe directo en la vinculación: el formulario valida contra las listas activas (más el valor ya
     * guardado) con reglas recalculadas desde esta vinculación, no desde lo que envía el navegador.
     */
    public function saveTerms(): void
    {
        $linkage = $this->freshLinkage;
        Gate::authorize('updateTerms', $linkage);

        $linkage->update($this->termsForm->payload($linkage));
        $this->showTerms = false;
        $this->refreshAll();
        $this->toastSuccess('Condiciones actualizadas');
    }

    // ── Líneas del Borrador ──────────────────────────────────────────────────────

    /**
     * Al cambiar el tipo de documento del accionista a uno distinto de NIT se descarta el
     * representante legal: solo lo lleva una persona jurídica.
     */
    public function updatedShareholderFormDocumentType(): void
    {
        if (! $this->shareholderForm->requiresLegalRepresentative()) {
            $this->shareholderForm->legal_representative_name = null;
            $this->shareholderForm->legal_representative_identification = null;
        }
    }

    /**
     * Agrega un accionista al Borrador (Policy update). Las líneas solo se tocan en la versión
     * abierta; el total ≤ 100 % lo valida ManageProviderVersionLines.
     */
    public function addShareholder(ManageProviderVersionLines $lines): void
    {
        Gate::authorize('update', $this->freshLinkage);
        $data = $this->shareholderForm->payload();

        $this->runLine(function () use ($lines, $data): void {
            $lines->addShareholder($this->openVersion(), $data);
            $this->shareholderForm->reset();
        }, 'shareholderForm');
    }

    /** Quita un accionista del Borrador; findOrFail sobre la versión abierta evita borrar líneas ajenas. */
    public function removeShareholder(int $shareholderId, ManageProviderVersionLines $lines): void
    {
        Gate::authorize('update', $this->freshLinkage);
        $this->runLine(fn () => $lines->removeShareholder($this->openVersion()->shareholders()->findOrFail($shareholderId)));
    }

    /** Agrega un familiar PEP al Borrador (Policy update); en jurídica se descartan los campos de natural. */
    public function addRelative(ManageProviderVersionLines $lines): void
    {
        Gate::authorize('update', $this->freshLinkage);
        $data = $this->relativeForm->payload();

        $this->runLine(function () use ($lines, $data): void {
            $lines->addPepRelative($this->openVersion(), $data);
            $this->relativeForm->reset();
        }, 'relativeForm');
    }

    /** Quita un familiar PEP del Borrador (Policy update). */
    public function removeRelative(int $relativeId, ManageProviderVersionLines $lines): void
    {
        Gate::authorize('update', $this->freshLinkage);
        $this->runLine(fn () => $lines->removePepRelative($this->openVersion()->pepRelatives()->findOrFail($relativeId)));
    }

    /** Adjunta un anexo al Borrador (Policy update); el archivo va al disco privado de anexos. */
    public function addDocument(ManageProviderVersionLines $lines): void
    {
        Gate::authorize('update', $this->freshLinkage);
        $data = $this->documentForm->payload();
        $file = $this->documentForm->file;

        $this->runLine(function () use ($lines, $data, $file): void {
            $lines->addDocument($this->openVersion(), $data, $file, $this->actor());
            $this->documentForm->reset();
        }, 'documentForm');
    }

    /** Quita un anexo del Borrador (Policy update). */
    public function removeDocument(int $documentId, ManageProviderVersionLines $lines): void
    {
        Gate::authorize('update', $this->freshLinkage);
        $this->runLine(fn () => $lines->removeDocument($this->openVersion()->documents()->findOrFail($documentId)));
    }

    // ── Descargas ────────────────────────────────────────────────────────────────

    /**
     * Descarga un anexo de cualquier versión del proveedor (disco privado). Policy view; el
     * whereHas garantiza que el anexo pertenezca a este proveedor.
     */
    public function downloadDocument(int $documentId): StreamedResponse
    {
        Gate::authorize('view', $this->freshLinkage);

        $document = ProviderVersionDocument::query()
            ->whereHas('version', fn ($query) => $query->where('provider_id', $this->freshLinkage->provider_id))
            ->findOrFail($documentId);

        return Storage::disk(ProviderVersionDocument::DISK)->download($document->path, $document->original_name);
    }

    /** PDF del formato de una versión (FO-300-01 natural, FO-300-37 jurídica); los datos sensibles solo para quien puede verlos. */
    public function downloadPdf(int $versionId): StreamedResponse
    {
        Gate::authorize('view', $this->freshLinkage);

        $version = $this->freshLinkage->provider->versions()->with(ProviderVersionPdf::RELATIONS)->findOrFail($versionId);
        $content = ProviderVersionPdf::render($version, $this->canViewSensitive);

        return response()->streamDownload(fn () => print ($content), $version->pdfFileName());
    }

    // ── Apoyo ────────────────────────────────────────────────────────────────────

    /** Versión en trámite; si no hay, error de negocio que runWorkflow/runLine muestran como aviso. */
    private function openVersion(): ProviderVersion
    {
        return $this->freshLinkage->provider->openVersion
            ?? throw ValidationException::withMessages(['version' => 'El proveedor no tiene una versión en trámite.']);
    }

    /** Versión sobre la que se firma (en trámite, o la vigente si una vinculación espera aprobación). */
    private function reviewVersion(): ProviderVersion
    {
        return $this->freshLinkage->provider->reviewVersion()
            ?? throw ValidationException::withMessages(['version' => 'El proveedor no tiene firmas pendientes.']);
    }

    /** Observaciones de la firma sin espacios alrededor, recortadas a 2000 caracteres; vacías = null. */
    private function notes(): ?string
    {
        $notes = trim($this->reviewNotes);

        return $notes === '' ? null : mb_substr($notes, 0, 2000);
    }

    /**
     * Ejecuta un paso del flujo y muestra los errores de negocio como aviso. Cualquier otra
     * excepción se registra en el log y se muestra un mensaje genérico. Si termina bien limpia las
     * observaciones, recarga la pantalla y muestra $success (si se indicó).
     */
    private function runWorkflow(Closure $step, ?string $success = null): void
    {
        try {
            $step();
        } catch (ValidationException $exception) {
            $this->toastError(collect($exception->errors())->flatten()->first());

            return;
        } catch (\Throwable $e) {
            Log::error('providers.workflow_failed', ['linkage' => $this->linkage->id, 'error' => $e->getMessage()]);
            $this->toastError('No se pudo completar la acción. Inténtalo de nuevo.');

            return;
        }

        $this->reset('reviewNotes', 'restrictiveListsCheckedOn');
        $this->refreshAll();

        if ($success !== null) {
            $this->toastSuccess($success);
        }
    }

    /**
     * Ejecuta un cambio de línea; los errores de negocio se muestran en el formulario indicado
     * (ej. "ownership_percentage" → "shareholderForm.ownership_percentage") y también como aviso.
     * Una llave que ya trae punto se deja tal cual.
     */
    private function runLine(Closure $change, ?string $formName = null): void
    {
        try {
            $change();
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $key = $formName && ! str_contains($field, '.') ? "{$formName}.{$field}" : $field;
                $this->addError($key, $messages[0]);
            }

            $this->toastError(collect($exception->errors())->flatten()->first());

            return;
        }

        $this->refreshAll();
    }

    /** Descarta las propiedades computadas que dependen del proveedor para recalcularlas. */
    private function refreshAll(): void
    {
        unset($this->freshLinkage, $this->defaultVersion, $this->viewingDefault, $this->version, $this->versions, $this->years,
            $this->canViewSensitive, $this->canEditDraft, $this->pendingApprovals);
    }

    /** Usuario autenticado que firma o ejecuta la acción. */
    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
