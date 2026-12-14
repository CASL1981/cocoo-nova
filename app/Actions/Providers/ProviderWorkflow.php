<?php

declare(strict_types=1);

namespace App\Actions\Providers;

use App\Actions\Signatures\RecordElectronicSignature;
use App\Enums\ProviderContactRole;
use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderRequestType;
use App\Enums\ProviderScope;
use App\Enums\ProviderVersionStatus;
use App\Enums\SignatureStep;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use App\Models\User;
use App\Support\ProviderApprovalRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * Punto único del flujo de una versión del formato FO-300-01 y de las vinculaciones.
 *
 * Borrador → En verificación → (Cumplimiento si es PEP) → En aprobación → Aprobada; rechazar
 * o devolver a Borrador desde cualquier revisión. La autorización (permisos, aprobadores y
 * oficial de cumplimiento) la decide ProviderLinkagePolicy antes de llamar a estos métodos;
 * aquí se validan los estados para que dos usuarios no avancen la misma versión a la vez.
 *
 * Cada paso que firma (enviar, verificar, cumplimiento, Gerencia en el sistema, aprobar) guarda
 * además la evidencia de la firma electrónica con RecordElectronicSignature; devolver a Borrador
 * y corregir un rechazo la anulan. Todos los métodos públicos lanzan ValidationException (clave
 * "version" salvo que se indique otra) cuando la versión cambió de estado o no cumple la regla.
 */
final class ProviderWorkflow
{
    public function __construct(
        private readonly ProviderApprovalRules $rules,
        private readonly RecordElectronicSignature $signatures,
    ) {}

    /**
     * Nueva versión en Borrador copiada de la vigente o, si no tiene vigente, de su última versión (un formato
     * histórico o uno rechazado), con sus tablas hijas.
     * Un proveedor básico (sin versiones) inicia su primer FO-300-01 con sus datos básicos.
     * Los anexos copian la referencia al archivo (no se duplica en disco).
     *
     * Número de la nueva versión = mayor número existente del proveedor (incluidas las eliminadas) + 1.
     * Ej.: versiones 1 y 2 → la nueva es la 3. Tipo de solicitud: Actualización si el proveedor tiene algún
     * formato aprobado (vigente, vencido o histórico: Provider::hasApprovedForm), Vinculación si no.
     *
     * Lanza ValidationException si ya hay una versión en trámite o si el proveedor ya tiene una versión
     * creada en el año en curso (regla anual).
     *
     * @return ProviderVersion El Borrador creado.
     */
    public function startUpdate(Provider $provider): ProviderVersion
    {
        return DB::transaction(function () use ($provider): ProviderVersion {
            $provider = Provider::query()->with('municipality')->lockForUpdate()->findOrFail($provider->id);

            if ($provider->openVersion()->exists()) {
                throw ValidationException::withMessages(['version' => 'El proveedor ya tiene una versión en trámite.']);
            }

            // Una sola solicitud por año calendario: una rechazada se corrige, no se reemplaza.
            if ($provider->hasVersionInYear(now()->year)) {
                throw ValidationException::withMessages(['version' => 'El proveedor ya tiene el FO-300-01 de '.now()->year.': solo se diligencia uno por año. Si fue rechazado, use "Corregir FO-300-01".']);
            }

            $children = ['contacts', 'shareholders', 'pepRelatives', 'documents'];
            // Actualización si alguna vez tuvo un formato aprobado (vigente, vencido o histórico del sistema anterior).
            $isUpdate = $provider->hasApprovedForm();
            $current = $provider->current_version_id !== null
                ? $provider->currentVersion()->with($children)->first()
                : $provider->versions()->with($children)->orderByDesc('number')->first();

            if ($current === null) {
                return $this->firstDraftFromBasicData($provider);
            }

            // Se copia el contenido del formato, salvo las cifras financieras (son del año anterior: se
            // diligencian de nuevo) y las firmas: envío, verificación, cumplimiento, Gerencia, rechazo y aprobación.
            $draft = $current->replicate([
                'status', ...array_keys(ProviderVersion::REVIEW_RESET), 'rejected_by', 'rejected_at', 'rejection_reason', 'approved_at',
                ...ProviderVersion::FINANCIAL_FIELDS,
            ]);
            $draft->fill([
                'number' => (int) $provider->versions()->withTrashed()->max('number') + 1,
                'request_type' => $isUpdate ? ProviderRequestType::Update : ProviderRequestType::Linkage,
                'status' => ProviderVersionStatus::Draft,
            ])->save();

            // Copia cada línea hija apuntando al nuevo Borrador (replicate quita id y fechas de la original).
            foreach ($children as $relation) {
                foreach ($current->{$relation} as $child) {
                    $draft->{$relation}()->create($child->replicate(['provider_version_id'])->getAttributes());
                }
            }

            return $draft;
        });
    }

    /**
     * Vincula un proveedor existente a otro proceso. En un proceso que no exige el formato
     * (Administrativo) la vinculación queda activa de inmediato. En los que lo exigen (Comercial),
     * si hay una versión en trámite la nueva vinculación se suma a su aprobación; si el formato de
     * este año ya está aprobado, el director la aprueba sobre la versión vigente; si no, se abre
     * una actualización (o el primer FO-300-01 de un proveedor básico) en Borrador. La vinculación administrativa
     * exige su criterio de evaluación FO-400-37 ($evaluationCriterionId) y la comercial su segmento ($commercialSegment).
     *
     * Si el proceso ya tuvo una vinculación eliminada o Rechazada se reutiliza esa fila (índice único
     * proveedor + proceso); el criterio y el segmento recibidos reemplazan los guardados, y si vienen
     * null (no aplican al proceso) se conservan los anteriores.
     *
     * Lanza ValidationException (clave "identification") si ya existe una vinculación vigente en ese
     * proceso, o si falta o no es válido el criterio o el segmento.
     *
     * @return ProviderLinkage La vinculación creada o reactivada.
     */
    public function link(Provider $provider, ProviderScope $scope, mixed $evaluationCriterionId = null, mixed $commercialSegment = null): ProviderLinkage
    {
        $criterionId = EvaluationCriterion::ensureFor($scope, $evaluationCriterionId);
        $segment = ProviderLinkage::ensureSegmentFor($scope, $commercialSegment);

        return DB::transaction(function () use ($provider, $scope, $criterionId, $segment): ProviderLinkage {
            $linkage = ProviderLinkage::withTrashed()->where('provider_id', $provider->id)->where('scope', $scope)->first();

            if ($linkage !== null && ! $linkage->trashed() && $linkage->status !== ProviderLinkageStatus::Rejected) {
                throw ValidationException::withMessages(['identification' => "El proveedor ya está vinculado como {$scope->label()}."]);
            }

            $linkage ??= new ProviderLinkage(['provider_id' => $provider->id, 'scope' => $scope]);
            $linkage->evaluation_criterion_id = $criterionId ?? $linkage->evaluation_criterion_id;
            $linkage->commercial_segment = $segment ?? $linkage->commercial_segment;
            // Al volver a vincular, el rechazo anterior deja de aplicar.
            $linkage->fill(ProviderLinkage::REJECTION_RESET);

            // Un proceso que no exige el formato (Administrativo) vincula de inmediato, sin aprobación.
            if (! $scope->requiresForm()) {
                $linkage->fill(['status' => ProviderLinkageStatus::Active, 'approved_at' => now()]);
                $linkage->trashed() ? $linkage->restore() : $linkage->save();

                return $linkage;
            }

            $linkage->status = ProviderLinkageStatus::Pending;

            // Una vinculación eliminada se restaura en lugar de duplicarla (índice único por proceso).
            $linkage->trashed() ? $linkage->restore() : $linkage->save();

            // Sin versión en trámite se abre un Borrador; si ya hay una, también esperará la firma de este proceso.
            // Si el formato de este año ya existe (regla anual), no se abre otro: la vinculación se aprueba
            // sobre el vigente o espera a que se corrija el rechazado.
            if (! $provider->openVersion()->exists() && ! $provider->hasVersionInYear(now()->year)) {
                $this->startUpdate($provider);
            }

            return $linkage;
        });
    }

    /**
     * Primera versión del FO-300-01 de un proveedor básico, prellenada con sus datos básicos.
     * El riesgo se recalcula al guardar el Borrador (SaveProviderVersion).
     *
     * Valores iniciales: no PEP y riesgo según el tipo de persona sin PEP (natural Medio, jurídica Bajo);
     * departamento = el padre de la ciudad básica; el contacto básico se guarda como Representante de ventas.
     */
    private function firstDraftFromBasicData(Provider $provider): ProviderVersion
    {
        $draft = $provider->versions()->create([
            'number' => (int) $provider->versions()->withTrashed()->max('number') + 1,
            'request_type' => ProviderRequestType::Linkage,
            'status' => ProviderVersionStatus::Draft,
            'person_type' => $provider->person_type,
            'document_type' => $provider->document_type,
            'identification' => $provider->identification,
            'name' => $provider->name,
            'email' => $provider->email,
            'phone' => $provider->phone,
            'address' => $provider->address,
            'municipality_id' => $provider->municipality_id,
            'department_id' => $provider->municipality?->parent_id,
            'is_pep' => false,
            'risk_level' => $provider->person_type->riskLevel(false),
        ]);

        if ($provider->contact_name !== null) {
            $draft->contacts()->create(['role' => ProviderContactRole::SalesRepresentative, 'name' => $provider->contact_name]);
        }

        return $draft;
    }

    /**
     * Requisitos del envío que dependen solo de lo que diligencia el proveedor: las cuatro declaraciones
     * obligatorias, la información financiera del año y, en natural con relación PEP, al menos un familiar marcado
     * "Es PEP". Los usan submit() y la firma del proveedor desde el enlace (ProviderFormInvitations::sign).
     *
     * @throws ValidationException (clave "version") con el primer requisito que falte
     */
    public static function ensureProviderDataComplete(ProviderVersion $version): void
    {
        $missing = array_filter(ProviderVersion::REQUIRED_DECLARATIONS, fn (string $field) => ! $version->{$field});

        if ($missing !== []) {
            throw ValidationException::withMessages(['version' => 'Para enviar la versión deben aceptarse las declaraciones de veracidad, tratamiento de datos, información recibida y origen de fondos.']);
        }

        // Una actualización anual nace sin cifras financieras: no se envía sin las del año.
        if ($version->missingFinancialData()) {
            throw ValidationException::withMessages(['version' => 'Diligencie la información financiera del año (ingresos'.($version->isNatural() ? '' : ', activos, pasivos y patrimonio').') antes de enviar.']);
        }

        // Formato natural: la persona PEP con quien tiene relación se registra en el grupo familiar.
        if ($version->isNatural() && $version->has_pep_relationship && ! $version->pepRelatives()->where('is_pep', true)->exists()) {
            throw ValidationException::withMessages(['version' => 'Declaró relación con un PEP: agréguelo en el grupo familiar PEP marcando "Es PEP", con su cargo.']);
        }
    }

    /**
     * Envía el Borrador a verificación; exige las declaraciones obligatorias.
     *
     * Antes de enviar exige: 1) y 2) ensureProviderDataComplete() (declaraciones, información financiera y, en natural con
     * relación PEP, un familiar marcado "Es PEP"); 3) el segmento comercial si hay una
     * vinculación comercial no rechazada; 4) al menos una vinculación Activa o Pendiente (quién aprueba);
     * Registra quién envió, cuándo y su cargo, y firma el paso Envío.
     * Lanza ValidationException si falta alguno de esos requisitos o si la versión no está en Borrador.
     */
    public function submit(ProviderVersion $version, User $actor): ProviderVersion
    {
        return $this->transition($version, [ProviderVersionStatus::Draft], function (ProviderVersion $version) use ($actor): void {
            self::ensureProviderDataComplete($version);

            // Segmento comercial obligatorio (2026-12-09): la vinculación comercial en trámite debe tenerlo.
            $commercialWithoutSegment = ProviderLinkage::query()->where('provider_id', $version->provider_id)->where('scope', ProviderScope::Commercial)
                ->where('status', '!=', ProviderLinkageStatus::Rejected)->whereNull('commercial_segment')->exists();

            if ($commercialWithoutSegment) {
                throw ValidationException::withMessages(['version' => 'Seleccione el segmento comercial del proveedor (Fabricante, Distribuidor o Laboratorio) antes de enviar.']);
            }

            // Las vinculaciones Inactivas no firman la aprobación (2026-12-09): sin ninguna Activa o Pendiente
            // la versión no tendría quién la apruebe.
            if ($this->rules->requiredScopes($version) === []) {
                throw ValidationException::withMessages(['version' => 'El proveedor no tiene vinculaciones activas ni pendientes: active la de su proceso antes de enviar.']);
            }

            $version->fill(['status' => ProviderVersionStatus::Verification, 'submitted_by' => $actor->id, 'submitted_at' => now(),
                'submitted_position' => $actor->positionName()]);
            $this->signatures->execute($version, SignatureStep::Submit, $actor);
        });
    }

    /**
     * Firma de verificación: un proveedor PEP pasa al oficial de cumplimiento; los demás a aprobación.
     * Solo desde En verificación; las observaciones son opcionales.
     *
     * Exige la fecha de consulta en listas restrictivas (2026-12-10; natural y jurídica): una sola fecha para el
     * representante legal y los accionistas (jurídica) o para la persona (natural). Única regla: no futura.
     * Se borra al devolver a Borrador o corregir un rechazo (ProviderVersion::REVIEW_RESET).
     */
    public function verify(ProviderVersion $version, User $actor, ?string $observations, ?string $restrictiveListsCheckedOn = null): ProviderVersion
    {
        $checkedOn = self::restrictiveListsDate($restrictiveListsCheckedOn);

        return $this->transition($version, [ProviderVersionStatus::Verification], function (ProviderVersion $version) use ($actor, $observations, $checkedOn): void {
            $version->fill([
                'status' => $version->is_pep ? ProviderVersionStatus::Compliance : ProviderVersionStatus::Approval,
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'verified_position' => $actor->positionName(),
                'verification_observations' => $observations,
                'restrictive_lists_checked_on' => $checkedOn,
            ]);
            $this->signatures->execute($version, SignatureStep::Verify, $actor);
        });
    }

    /**
     * Visto bueno del oficial de cumplimiento (o su suplente) a un proveedor PEP: pasa de Cumplimiento
     * a En aprobación y firma el paso Cumplimiento.
     */
    public function certifyCompliance(ProviderVersion $version, User $actor, ?string $observations): ProviderVersion
    {
        return $this->transition($version, [ProviderVersionStatus::Compliance], function (ProviderVersion $version) use ($actor, $observations): void {
            $version->fill([
                'status' => ProviderVersionStatus::Approval,
                'compliance_by' => $actor->id,
                'compliance_at' => now(),
                'compliance_position' => $actor->positionName(),
                'compliance_observations' => $observations,
            ]);
            $this->signatures->execute($version, SignatureStep::Compliance, $actor);
        });
    }

    /**
     * Observación del oficial de cumplimiento a un proveedor que no es PEP, cuando lo considere
     * necesario. No es una etapa: la versión sigue en el mismo estado.
     *
     * Se permite en En verificación o En aprobación; reemplaza una observación anterior (mismas
     * columnas compliance_*) y su firma. Lanza ValidationException si el proveedor es PEP.
     */
    public function addComplianceObservation(ProviderVersion $version, User $actor, string $observations): ProviderVersion
    {
        return $this->transition($version, [ProviderVersionStatus::Verification, ProviderVersionStatus::Approval],
            function (ProviderVersion $version) use ($actor, $observations): void {
                if ($version->is_pep) {
                    throw ValidationException::withMessages(['version' => 'Un proveedor PEP se revisa con el visto bueno de cumplimiento.']);
                }

                $version->fill([
                    'compliance_by' => $actor->id,
                    'compliance_at' => now(),
                    'compliance_position' => $actor->positionName(),
                    'compliance_observations' => $observations,
                ]);
                $this->signatures->execute($version, SignatureStep::Compliance, $actor);
            });
    }

    /**
     * Aprobación de Gerencia en el sistema (PEP con el modo "en el sistema"). Si los directores ya
     * aprobaron sus vinculaciones, la versión queda aprobada.
     *
     * La fecha de firma es hoy. Lanza ValidationException si la versión no está En aprobación o si
     * el usuario no puede aprobar como Gerencia (ProviderApprovalRules::canApproveAsManagement).
     */
    public function approveAsManagement(ProviderVersion $version, User $actor, ?string $observations): ProviderVersion
    {
        return DB::transaction(function () use ($version, $actor, $observations): ProviderVersion {
            $version = $this->lock($version, [ProviderVersionStatus::Approval]);

            if (! $this->rules->canApproveAsManagement($version, $actor)) {
                throw ValidationException::withMessages(['version' => 'Esta versión no espera tu aprobación como Gerencia.']);
            }

            $version->fill($this->managementSignature($actor, true, today()->toDateString(), $observations))->save();
            $this->signatures->execute($version, SignatureStep::Management, $actor);

            if ($this->rules->isFullyApproved($version)) {
                $this->finalize($version, $actor);
            }

            return $version;
        });
    }

    /**
     * Registra la firma física de Gerencia de un proveedor PEP (modo "en físico"). Es informativa:
     * no cambia el estado ni bloquea la aprobación del director.
     *
     * No genera firma electrónica (la firma es en papel); $signedOn es la fecha del papel (Y-m-d).
     * Se admite En aprobación o ya Aprobada. Lanza ValidationException si el modo configurado no es
     * "en físico" o el proveedor no es PEP (ProviderApprovalRules::acceptsPhysicalManagementApproval).
     */
    public function registerPhysicalManagementApproval(ProviderVersion $version, User $actor, string $signedOn, ?string $observations): ProviderVersion
    {
        return $this->transition($version, [ProviderVersionStatus::Approval, ProviderVersionStatus::Approved],
            function (ProviderVersion $version) use ($actor, $signedOn, $observations): void {
                if (! $this->rules->acceptsPhysicalManagementApproval($version)) {
                    throw ValidationException::withMessages(['version' => 'Esta versión no admite el registro de la firma física de Gerencia.']);
                }

                $version->fill($this->managementSignature($actor, false, $signedOn, $observations));
            });
    }

    /**
     * Columnas management_* de la firma de Gerencia. $inSystem = true si firmó en el sistema,
     * false si se registró la firma física; management_registered_at = momento del registro.
     *
     * @return array<string, mixed>
     */
    private function managementSignature(User $actor, bool $inSystem, string $signedOn, ?string $observations): array
    {
        return [
            'management_by' => $actor->id,
            'management_position' => $actor->positionName(),
            'management_in_system' => $inSystem,
            'management_signed_on' => $signedOn,
            'management_registered_at' => now(),
            'management_observations' => $observations,
        ];
    }

    /**
     * Firma de aprobación de los procesos que le corresponden al usuario. Cuando todas las
     * vinculaciones están aprobadas, la versión pasa a ser la vigente y las pendientes se activan.
     *
     * Dos casos: 1) versión En aprobación: guarda la aprobación por proceso y, si con ella queda
     * completa (y Gerencia cuando aplica), la finaliza; 2) versión ya Aprobada y vigente (otro proceso
     * se vinculó ese año): solo activa las vinculaciones Pendientes de los procesos firmados.
     * Lanza ValidationException si el usuario no tiene procesos por aprobar o la versión aprobada no es la vigente.
     *
     * @return list<ProviderScope> Tipos aprobados en esta firma.
     */
    public function approve(ProviderVersion $version, User $actor, ?string $observations): array
    {
        return DB::transaction(function () use ($version, $actor, $observations): array {
            $version = $this->lock($version, [ProviderVersionStatus::Approval, ProviderVersionStatus::Approved]);
            $this->ensureCurrentWhenApproved($version);
            $scopes = $this->rules->scopesApprovableBy($version, $actor);

            if ($scopes === []) {
                throw ValidationException::withMessages(['version' => 'No tienes vinculaciones pendientes por aprobar en esta versión.']);
            }

            foreach ($scopes as $scope) {
                // Sobre la vigente puede existir la firma de una vinculación anterior del mismo proceso.
                $version->approvals()->updateOrCreate(['scope' => $scope], [
                    'user_id' => $actor->id, 'user_position' => $actor->positionName(), 'approved_at' => now(), 'observations' => $observations,
                ]);
                $this->signatures->execute($version, SignatureStep::approvalFor($scope), $actor);
            }

            if ($version->status === ProviderVersionStatus::Approved) {
                // Vinculación nueva sobre el formato vigente: se activa sin cambiar la versión ni su vencimiento.
                ProviderLinkage::query()->where('provider_id', $version->provider_id)
                    ->where('status', ProviderLinkageStatus::Pending)
                    ->whereIn('scope', $scopes)
                    ->update(['status' => ProviderLinkageStatus::Active, 'approved_by' => $actor->id, 'approved_at' => now()]);
            } elseif ($this->rules->isFullyApproved($version)) {
                $this->finalize($version, $actor);
            }

            return $scopes;
        });
    }

    /**
     * Rechaza una versión en revisión; las vinculaciones que nunca se aprobaron quedan Rechazadas, con quién,
     * cuándo y el motivo.
     *
     * Sobre la versión vigente (vinculación nueva del mismo año) el formato aprobado no cambia: solo se rechazan
     * las vinculaciones Pendientes de los procesos que el usuario puede aprobar (igual que approve()); las de otros
     * procesos siguen esperando a su director. El motivo queda en la vinculación.
     *
     * Lanza ValidationException si la versión está en Borrador o Rechazada, si es Aprobada pero no la vigente o si
     * el usuario no tiene vinculaciones pendientes que le correspondan.
     */
    public function reject(ProviderVersion $version, User $actor, string $reason): ProviderVersion
    {
        $rejection = ['status' => ProviderLinkageStatus::Rejected, 'rejected_by' => $actor->id, 'rejected_at' => now(), 'rejection_reason' => $reason];

        return $this->transition($version, ProviderVersionStatus::cases(), function (ProviderVersion $version) use ($actor, $reason, $rejection): void {
            if ($version->status === ProviderVersionStatus::Approved) {
                $this->ensureCurrentWhenApproved($version);
                $scopes = $this->rules->scopesApprovableBy($version, $actor);

                if ($scopes === []) {
                    throw ValidationException::withMessages(['version' => 'No tienes vinculaciones pendientes por rechazar en esta versión.']);
                }

                ProviderLinkage::query()->where('provider_id', $version->provider_id)
                    ->where('status', ProviderLinkageStatus::Pending)
                    ->whereIn('scope', $scopes)
                    ->update($rejection);

                return;
            }

            if (! $version->status->isUnderReview()) {
                throw ValidationException::withMessages(['version' => 'Solo se rechaza una versión en revisión.']);
            }

            $version->fill([
                'status' => ProviderVersionStatus::Rejected,
                'rejected_by' => $actor->id,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ]);

            ProviderLinkage::query()->where('provider_id', $version->provider_id)
                ->where('status', ProviderLinkageStatus::Pending)
                ->update($rejection);
        });
    }

    /**
     * Devuelve a Borrador una versión en revisión para corregirla; descarta firmas y aprobaciones.
     * Borra las aprobaciones por proceso, anula las firmas electrónicas y limpia las columnas de
     * ProviderVersion::REVIEW_RESET (quién envió, verificó, cumplimiento, Gerencia y sus cargos).
     */
    public function returnToDraft(ProviderVersion $version): ProviderVersion
    {
        return $this->transition($version, [ProviderVersionStatus::Verification, ProviderVersionStatus::Compliance, ProviderVersionStatus::Approval],
            function (ProviderVersion $version): void {
                $version->approvals()->delete();
                $this->signatures->voidAll($version);
                $version->fill(['status' => ProviderVersionStatus::Draft, ...ProviderVersion::REVIEW_RESET]);
            });
    }

    /**
     * Reabre una versión Rechazada para corregirla (regla anual: no se crea otra solicitud ese año).
     * Vuelve a Borrador con el mismo número, se descartan las firmas y las vinculaciones rechazadas
     * vuelven a Pendientes. El motivo del rechazo se conserva para que se vea qué corregir.
     *
     * Lanza ValidationException si no es la última versión del proveedor (mayor número, sin contar
     * eliminadas) o si ya hay otra versión en trámite.
     */
    public function correctRejected(ProviderVersion $version): ProviderVersion
    {
        return $this->transition($version, [ProviderVersionStatus::Rejected], function (ProviderVersion $version): void {
            $latest = (int) $version->provider->versions()->max('number');

            if ($version->number !== $latest || $version->provider->openVersion()->exists()) {
                throw ValidationException::withMessages(['version' => 'Solo se corrige la última versión del proveedor y sin otra en trámite.']);
            }

            $version->approvals()->delete();
            $this->signatures->voidAll($version);
            $version->fill(['status' => ProviderVersionStatus::Draft, ...ProviderVersion::REVIEW_RESET]);

            ProviderLinkage::query()->where('provider_id', $version->provider_id)
                ->where('status', ProviderLinkageStatus::Rejected)
                ->update(['status' => ProviderLinkageStatus::Pending, ...ProviderLinkage::REJECTION_RESET]);
        });
    }

    /**
     * Fecha de consulta en listas restrictivas validada como 'Y-m-d': obligatoria, con formato de fecha y no
     * futura (hoy se acepta). Lanza ValidationException sobre 'restrictiveListsCheckedOn'.
     */
    public static function restrictiveListsDate(?string $value): string
    {
        $validator = Validator::make(['restrictiveListsCheckedOn' => $value],
            ['restrictiveListsCheckedOn' => ['required', 'date', 'before_or_equal:today']],
            [], ['restrictiveListsCheckedOn' => 'fecha de consulta en listas restrictivas']);

        return CarbonImmutable::parse((string) $validator->validate()['restrictiveListsCheckedOn'])->toDateString();
    }

    /** Sobre una versión aprobada solo se firma si es la vigente del proveedor. */
    private function ensureCurrentWhenApproved(ProviderVersion $version): void
    {
        if ($version->status === ProviderVersionStatus::Approved && $version->provider->current_version_id !== $version->id) {
            throw ValidationException::withMessages(['version' => 'Solo se firman vinculaciones sobre la versión vigente del proveedor.']);
        }
    }

    /**
     * La versión aprobada pasa a ser la vigente: resumen del proveedor y vinculaciones pendientes activas.
     *
     * Próxima actualización: next_update_on = fecha de aprobación + UPDATE_PERIOD_MONTHS (12 meses).
     * Ej.: aprobada el 20/04/2026 → next_update_on = 20/04/2027 (Provider::updateIsDue la marca vencida ese día).
     * Sin desbordar el mes: aprobada el 29/02/2028 → 28/02/2029 (no 01/03/2029).
     */
    private function finalize(ProviderVersion $version, User $actor): void
    {
        $approvedAt = now();
        $version->fill(['status' => ProviderVersionStatus::Approved, 'approved_at' => $approvedAt])->save();

        $version->provider->update([
            'current_version_id' => $version->id,
            'person_type' => $version->person_type,
            'document_type' => $version->document_type,
            'identification' => $version->identification,
            'name' => $version->name,
            // Los datos básicos quedan iguales a los del formato aprobado.
            'email' => $version->email,
            'phone' => $version->phone,
            'address' => $version->address,
            'municipality_id' => $version->municipality_id,
            'risk_level' => $version->risk_level,
            'is_pep' => $version->is_pep,
            'next_update_on' => $approvedAt->addMonthsNoOverflow(Provider::UPDATE_PERIOD_MONTHS)->toDateString(),
        ]);

        ProviderLinkage::query()->where('provider_id', $version->provider_id)
            ->where('status', ProviderLinkageStatus::Pending)
            ->update(['status' => ProviderLinkageStatus::Active, 'approved_by' => $actor->id, 'approved_at' => $approvedAt]);
    }

    /**
     * Cambia el estado con bloqueo de fila y validación del estado de origen.
     *
     * Abre una transacción, bloquea la versión (debe estar en uno de los estados $from), aplica el
     * cambio y la guarda. Si $change lanza una excepción, la transacción se revierte completa.
     *
     * @param  list<ProviderVersionStatus>  $from
     * @param  callable(ProviderVersion): void  $change
     */
    private function transition(ProviderVersion $version, array $from, callable $change): ProviderVersion
    {
        return DB::transaction(function () use ($version, $from, $change): ProviderVersion {
            $version = $this->lock($version, $from);
            $change($version);
            $version->save();

            return $version;
        });
    }

    /**
     * Relee la versión con bloqueo de fila (lockForUpdate) y verifica que su estado esté en $from;
     * si otro usuario la avanzó entretanto, lanza ValidationException pidiendo actualizar la página.
     *
     * @param  list<ProviderVersionStatus>  $from
     */
    private function lock(ProviderVersion $version, array $from): ProviderVersion
    {
        $locked = ProviderVersion::query()->with('provider')->lockForUpdate()->findOrFail($version->id);

        if (! in_array($locked->status, $from, true)) {
            throw ValidationException::withMessages(['version' => "La versión cambió de estado ({$locked->status->label()}): actualiza la página."]);
        }

        return $locked;
    }
}
