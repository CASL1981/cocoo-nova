<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Enums\ProviderVersionStatus;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use App\Models\User;
use App\Support\PermissionCatalog;
use App\Support\ProviderApprovalRules;

/**
 * Autorización de proveedores por proceso (líneas administrative-providers y commercial-providers).
 *
 * Cada vinculación se autoriza con la línea de permisos de su tipo, así un proceso no gestiona
 * los proveedores del otro. La verificación exige el permiso de procesar y, si están configurados,
 * uno de los cargos verificadores. Las firmas de aprobación no dependen de permisos: director del
 * proceso (siempre), oficial de cumplimiento (PEP) y Gerencia si aprueba en el sistema; también
 * necesitan "read" para entrar a la pantalla.
 *
 * Convención: "permiso X" = `{slug}-X`, donde el slug sale del scope de la vinculación
 * (administrative-providers o commercial-providers; ProviderScope::module()). Las reglas de
 * director/reemplazo, oficial de cumplimiento, Gerencia y cargos verificadores las resuelve
 * ProviderApprovalRules. "Versión abierta" = la que está en trámite (Borrador o en revisión).
 */
final class ProviderLinkagePolicy
{
    public function __construct(private readonly ProviderApprovalRules $rules) {}

    /**
     * Ver el listado: permiso read del scope indicado. Sin tipo (ej. exportación genérica) basta
     * con leer alguna de las dos líneas.
     */
    public function viewAny(User $actor, ?ProviderScope $scope = null): bool
    {
        $scopes = $scope ? [$scope] : ProviderScope::cases();

        foreach ($scopes as $candidate) {
            if ($this->allows($actor, $candidate, 'read')) {
                return true;
            }
        }

        return false;
    }

    /** Ver el detalle: permiso read del scope de la vinculación (también lo necesitan los aprobadores). */
    public function view(User $actor, ProviderLinkage $linkage): bool
    {
        return $this->allows($actor, $linkage->scope, 'read');
    }

    /** Registrar un tercero nuevo o vincular uno existente al proceso: permiso create del scope. */
    public function create(User $actor, ProviderScope $scope): bool
    {
        return $this->allows($actor, $scope, 'create');
    }

    /**
     * Editar el Borrador abierto del proveedor (datos, contactos, accionistas, familiares y anexos):
     * permiso update del scope y versión abierta en estado Borrador. En revisión no se edita.
     */
    public function update(User $actor, ProviderLinkage $linkage): bool
    {
        return $this->allows($actor, $linkage->scope, 'update')
            && $this->openVersion($linkage)?->status === ProviderVersionStatus::Draft;
    }

    /**
     * Editar el registro básico: proveedor sin FO-300-01 vigente, en trámite ni rechazado, de un proceso
     * que no exige el formato a todos sus proveedores (Administrativo).
     * Requiere: permiso update del scope, scope sin requiresForm(), vinculación no eliminada, sin
     * versión vigente (current_version_id nulo), sin versión abierta y última versión no Rechazada.
     */
    public function updateBasic(User $actor, ProviderLinkage $linkage): bool
    {
        if (! $this->allows($actor, $linkage->scope, 'update') || $linkage->scope->requiresForm() || $linkage->trashed()) {
            return false;
        }

        // Sin formato vigente ni en trámite. Si el último fue rechazado, los datos se corrigen en el
        // FO-300-01; los formatos de años anteriores (histórico) no impiden la edición básica.
        $provider = $linkage->loadMissing(['provider.openVersion', 'provider.latestVersion'])->provider;

        return $provider->current_version_id === null && $provider->openVersion === null
            && $provider->latestVersion?->status !== ProviderVersionStatus::Rejected;
    }

    /**
     * Condiciones del proceso (segmento, condición y plazo de pago y criterio FO-400-37): se
     * negocian en cualquier momento, sin importar el estado de la versión. Permiso update del
     * scope y vinculación no eliminada.
     */
    public function updateTerms(User $actor, ProviderLinkage $linkage): bool
    {
        return $this->allows($actor, $linkage->scope, 'update') && ! $linkage->trashed();
    }

    /**
     * Enviar el Borrador a verificación: mismas condiciones que update (permiso update + Borrador).
     * Los datos obligatorios del envío (declaraciones, cifras financieras, segmento) los valida
     * ProviderWorkflow::submit.
     */
    public function submit(User $actor, ProviderLinkage $linkage): bool
    {
        return $this->update($actor, $linkage);
    }

    /**
     * Abrir la actualización anual (o el primer FO-300-01 de un proveedor básico) cuando no hay
     * versión en trámite ni otra solicitud del año en curso (regla anual).
     * Requiere permiso create del scope (abrir una versión equivale a registrar una solicitud).
     * El año se cuenta por la fecha de creación de la versión (Provider::hasVersionInYear). Ej.: con
     * una versión creada en marzo de 2026, la siguiente se puede abrir desde el 1 de enero de 2027.
     */
    public function startUpdate(User $actor, ProviderLinkage $linkage): bool
    {
        return $this->allows($actor, $linkage->scope, 'create')
            && $this->openVersion($linkage) === null
            && ! $linkage->provider->hasVersionInYear(now()->year);
    }

    /**
     * Enviar, reenviar o anular el enlace del proveedor para la actualización anual (2026-12-11): permisos create y
     * update del scope (abrir la actualización y editar su Borrador), vinculación no eliminada y algún FO-300-01
     * aprobado: vigente, vencido o histórico del sistema anterior (ampliado el 2026-12-14), o cualquier proveedor
     * si Datos de la empresa lo permite (Provider::canReceiveFormLink, 2026-12-18).
     * Sin versión en trámite aplica la regla anual de startUpdate; con versión en trámite, debe estar en Borrador
     * (el enlace se puede reenviar mientras el usuario interno no la envíe a verificación).
     */
    public function inviteProvider(User $actor, ProviderLinkage $linkage): bool
    {
        if (! $this->allows($actor, $linkage->scope, 'create') || ! $this->allows($actor, $linkage->scope, 'update')
            || $linkage->trashed() || ! $linkage->provider->canReceiveFormLink()) {
            return false;
        }

        $open = $this->openVersion($linkage);

        return $open === null
            ? ! $linkage->provider->hasVersionInYear(now()->year)
            : $open->status === ProviderVersionStatus::Draft;
    }

    /**
     * "Corregir FO-300-01": reabrir la última versión si fue Rechazada (vuelve a Borrador con el
     * mismo número). Permiso reverse del scope y sin otra versión abierta.
     */
    public function correctRejected(User $actor, ProviderLinkage $linkage): bool
    {
        if (! $this->allows($actor, $linkage->scope, 'reverse') || $this->openVersion($linkage) !== null) {
            return false;
        }

        return $linkage->loadMissing('provider.latestVersion')->provider->latestVersion?->status === ProviderVersionStatus::Rejected;
    }

    /**
     * Firma de verificación: permiso process del scope y, si están configurados, uno de los
     * cargos verificadores del tipo (CompanySettings::provider_verifier_positions); la versión
     * abierta debe estar En verificación. La misma condición permite rechazar en esa etapa.
     */
    public function verify(User $actor, ProviderLinkage $linkage): bool
    {
        return $this->canVerify($actor, $linkage)
            && $this->openVersion($linkage)?->status === ProviderVersionStatus::Verification;
    }

    /**
     * Observación del oficial de cumplimiento (principal o suplente) a un proveedor no PEP con la
     * versión En verificación o En aprobación. Solo informa: no cambia el estado. No depende de permisos.
     */
    public function addComplianceObservation(User $actor, ProviderLinkage $linkage): bool
    {
        $version = $this->openVersion($linkage);

        return $version !== null && ! $version->is_pep
            && in_array($version->status, [ProviderVersionStatus::Verification, ProviderVersionStatus::Approval], true)
            && $this->rules->isComplianceOfficer($actor);
    }

    /**
     * Aprobación de Gerencia en el sistema (PEP con el modo "en el sistema"): el director de
     * Gerencia o su reemplazo, según ProviderApprovalRules::canApproveAsManagement. Sin permisos de rol.
     */
    public function approveAsManagement(User $actor, ProviderLinkage $linkage): bool
    {
        $version = $this->openVersion($linkage);

        return $version !== null && $this->rules->canApproveAsManagement($version, $actor);
    }

    /**
     * Registrar la firma física de Gerencia: quien tenga el permiso process del scope, sobre la
     * versión en trámite o, si no hay, la vigente (el papel firmado puede llegar después de
     * aprobar). Solo en modo físico y para versiones que la admiten (acceptsPhysicalManagementApproval).
     */
    public function registerManagementApproval(User $actor, ProviderLinkage $linkage): bool
    {
        $version = $this->signedVersion($linkage);

        return $version !== null && $this->allows($actor, $linkage->scope, 'process')
            && $this->rules->acceptsPhysicalManagementApproval($version);
    }

    /**
     * Visto bueno del oficial de cumplimiento (proveedor PEP): el oficial principal o el suplente
     * de Datos de la empresa, con la versión abierta en etapa Cumplimiento. Sin permisos de rol.
     */
    public function certifyCompliance(User $actor, ProviderLinkage $linkage): bool
    {
        return $this->openVersion($linkage)?->status === ProviderVersionStatus::Compliance
            && $this->rules->isComplianceOfficer($actor);
    }

    /**
     * Firma de aprobación: el usuario es director (o reemplazo vigente con alcance "todas las
     * funciones") del proceso de al menos una vinculación pendiente de la versión. La versión puede
     * estar En aprobación o ya Aprobada (vinculación de otro proceso agregada en el año del
     * formato vigente, que se aprueba sin abrir versión nueva). Sin permisos de rol.
     */
    public function approve(User $actor, ProviderLinkage $linkage): bool
    {
        $version = $this->reviewVersion($linkage);

        return in_array($version?->status, [ProviderVersionStatus::Approval, ProviderVersionStatus::Approved], true)
            && $this->rules->scopesApprovableBy($version, $actor) !== [];
    }

    /**
     * Rechazar una versión en revisión: quien verifica (process), el oficial de cumplimiento
     * en su etapa o un aprobador en la suya. En aprobación también puede rechazar Gerencia (modo
     * sistema); sobre una versión ya Aprobada, solo el aprobador de la vinculación pendiente.
     */
    public function reject(User $actor, ProviderLinkage $linkage): bool
    {
        $version = $this->reviewVersion($linkage);

        return match ($version?->status) {
            ProviderVersionStatus::Verification => $this->canVerify($actor, $linkage),
            ProviderVersionStatus::Compliance => $this->rules->isComplianceOfficer($actor),
            ProviderVersionStatus::Approval => $this->rules->scopesApprovableBy($version, $actor) !== [] || $this->rules->canApproveAsManagement($version, $actor),
            ProviderVersionStatus::Approved => $this->rules->scopesApprovableBy($version, $actor) !== [],
            default => false,
        };
    }

    /**
     * Devolver a Borrador una versión en revisión (verificación, cumplimiento o aprobación) para
     * corregirla: permiso reverse del scope. Las firmas electrónicas de la versión se anulan.
     */
    public function returnToDraft(User $actor, ProviderLinkage $linkage): bool
    {
        return $this->allows($actor, $linkage->scope, 'reverse')
            && (bool) $this->openVersion($linkage)?->status->isUnderReview();
    }

    /** Activar o inactivar solo vinculaciones ya aprobadas (Activa/Inactiva): permiso toggle del scope. */
    public function toggle(User $actor, ProviderLinkage $linkage): bool
    {
        return $this->allows($actor, $linkage->scope, 'toggle') && $linkage->isApproved();
    }

    /**
     * Eliminar (lógicamente) solo vinculaciones que nunca se aprobaron (Pendientes o Rechazadas):
     * permiso delete del scope. Una aprobada se inactiva, no se elimina.
     */
    public function delete(User $actor, ProviderLinkage $linkage): bool
    {
        return $this->allows($actor, $linkage->scope, 'delete')
            && in_array($linkage->status, [ProviderLinkageStatus::Pending, ProviderLinkageStatus::Rejected], true);
    }

    /** Restaurar una vinculación eliminada: permiso reverse del scope (convención del proyecto). */
    public function restore(User $actor, ProviderLinkage $linkage): bool
    {
        return $this->allows($actor, $linkage->scope, 'reverse');
    }

    /**
     * Datos sensibles (ingresos, información financiera, PEP, grupo de protección; Ley 1581):
     * quien verifica, los aprobadores y el oficial de cumplimiento.
     * En concreto: permiso process del scope (no exige el cargo verificador), oficial de
     * cumplimiento, o aprobador de una vinculación pendiente con la versión En aprobación o Aprobada.
     */
    public function viewSensitive(User $actor, ProviderLinkage $linkage): bool
    {
        if ($this->allows($actor, $linkage->scope, 'process') || $this->rules->isComplianceOfficer($actor)) {
            return true;
        }

        $version = $this->reviewVersion($linkage);

        return $version !== null && in_array($version->status, [ProviderVersionStatus::Approval, ProviderVersionStatus::Approved], true)
            && $this->rules->scopesApprovableBy($version, $actor) !== [];
    }

    /**
     * Columnas sensibles (financieras, PEP, grupo de protección) en los reportes de proveedores de un proceso
     * (2026-12-14): la misma regla de viewSensitive para todo el proceso, sin el caso del aprobador de una
     * vinculación puntual. Permiso process del scope u oficial de cumplimiento (o su suplente).
     */
    public function viewSensitiveReport(User $actor, ProviderScope $scope): bool
    {
        return $this->allows($actor, $scope, 'process') || $this->rules->isComplianceOfficer($actor);
    }

    /**
     * Reporte de terceros PEP (2026-12-14): quien puede ver los datos sensibles de algún proceso. Cada usuario ve
     * solo los proveedores de los procesos donde los puede ver (el oficial de cumplimiento, de todos).
     */
    public function viewPepReport(User $actor): bool
    {
        return collect(ProviderScope::cases())->contains(fn (ProviderScope $scope): bool => $this->viewSensitiveReport($actor, $scope));
    }

    /** El usuario tiene el permiso `{slug del scope}-{acción}` (ej. commercial-providers-process). */
    private function allows(User $actor, ProviderScope $scope, string $action): bool
    {
        return $actor->hasPermissionTo(PermissionCatalog::permissionName($scope->module(), $action));
    }

    /** Puede verificar: permiso process del scope y cargo verificador (si hay cargos configurados). */
    private function canVerify(User $actor, ProviderLinkage $linkage): bool
    {
        return $this->allows($actor, $linkage->scope, 'process') && $this->rules->canVerifyByPosition($actor, $linkage->scope);
    }

    /** Versión en trámite o, si no hay, la vigente (la firma física de Gerencia puede llegar después). */
    private function signedVersion(ProviderLinkage $linkage): ?ProviderVersion
    {
        $provider = $linkage->loadMissing(['provider.openVersion', 'provider.currentVersion'])->provider;

        return $provider->openVersion ?? $provider->currentVersion;
    }

    /** Versión en trámite del proveedor (Borrador o en revisión); null si no hay. */
    private function openVersion(ProviderLinkage $linkage): ?ProviderVersion
    {
        return $linkage->loadMissing('provider.openVersion')->provider->openVersion;
    }

    /** Versión sobre la que se firma (en trámite, o la vigente si hay una vinculación esperando). */
    private function reviewVersion(ProviderLinkage $linkage): ?ProviderVersion
    {
        return $linkage->loadMissing(['provider.openVersion', 'provider.currentVersion', 'provider.linkages'])->provider->reviewVersion();
    }
}
