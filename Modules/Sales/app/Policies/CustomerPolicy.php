<?php

declare(strict_types=1);

namespace Modules\Sales\App\Policies;

use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;
use Modules\Sales\App\Enums\CustomerStatus;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerVersion;
use Modules\Sales\App\Support\CustomerApprovalRules;

/**
 * Autorización de Ventas → Clientes (línea customers).
 *
 * - update: permiso update y un formato en Borrador (solo el Borrador se edita). Enviar a verificación = update.
 * - Flujo del formato (CustomerWorkflow): startUpdate (create), verify (process + cargo verificador), certifyCompliance
 *   (oficial de cumplimiento), approve (director o reemplazo del proceso que aprueba, en el sistema),
 *   registerPhysicalApproval (process, firma de Gerencia en papel), reject (quien actúa en la etapa), returnToDraft y
 *   correctRejected (reverse). Las reglas de quién aprueba están en CustomerApprovalRules.
 * - inviteCustomer / inviteAny: enviar el enlace del cliente (create + update; fase 3).
 * - updateInternal: editar el espacio reservado de la empresa en cualquier estado del formato (update).
 * - delete: solo un cliente Pendiente o Rechazado que nunca tuvo un formato aprobado (un error de registro); restore = reverse.
 * - toggle: solo Activo ↔ Inactivo (Pendiente y Rechazado dependen de su formato).
 * - viewSensitive: customers-process (información financiera y PEP del formulario).
 * - Duplicar no aplica: cada cliente es un tercero único.
 */
final class CustomerPolicy
{
    use HasStandardModuleAbilities {
        update as private updatePermission;
        delete as private deletePermission;
        toggle as private togglePermission;
    }

    protected string $module = 'customers';

    public function __construct(private readonly CustomerApprovalRules $rules) {}

    public function update(User $actor, Model $model): bool
    {
        return $this->updatePermission($actor, $model) && $model instanceof Customer
            && ! $model->trashed() && $model->openVersion?->isDraft() === true;
    }

    public function delete(User $actor, Model $model): bool
    {
        return $this->deletePermission($actor, $model) && $model instanceof Customer && $model->canBeDeleted();
    }

    public function toggle(User $actor, Model $model): bool
    {
        return $this->togglePermission($actor, $model) && $model instanceof Customer && $model->canToggleStatus();
    }

    public function duplicate(User $actor, Model $model): bool
    {
        return false;
    }

    /** Enviar el Borrador a verificación: quien puede editarlo. */
    public function submit(User $actor, Customer $customer): bool
    {
        return $this->update($actor, $customer);
    }

    /**
     * Abrir la actualización anual (o el primer formato de un cliente de la carga inicial): permiso create, cliente no
     * eliminado, sin formato en trámite ni otro del año en curso (regla anual).
     */
    public function startUpdate(User $actor, Customer $customer): bool
    {
        return $this->can($actor, 'create') && ! $customer->trashed()
            && $customer->openVersion === null && ! $customer->hasVersionInYear(now()->year);
    }

    /**
     * Enviar el enlace del cliente (fase 3): permisos create y update, cliente no eliminado ni inactivo y que pueda
     * recibirlo (Customer::canReceiveFormLink: con formato aprobado o según Datos de la empresa). Sin formato en trámite
     * aplica la regla anual; con formato en trámite debe estar en Borrador. Envío masivo = permisos create y update
     * (inviteAny); cada cliente se valida al enviar.
     */
    public function inviteCustomer(User $actor, Customer $customer): bool
    {
        if (! $this->inviteAny($actor) || $customer->trashed() || $customer->status === CustomerStatus::Inactive || ! $customer->canReceiveFormLink()) {
            return false;
        }

        $open = $customer->openVersion;

        return $open === null ? ! $customer->hasVersionInYear(now()->year) : $open->isDraft();
    }

    /**
     * Editar el espacio reservado de la empresa sin editar el formato (2026-12-22): permiso update y cliente no
     * eliminado, con el formato en cualquier estado (las reglas del asociado están en UpdateCustomerInternal).
     */
    public function updateInternal(User $actor, Customer $customer): bool
    {
        return $this->can($actor, 'update') && ! $customer->trashed();
    }

    /** Permisos para enviar enlaces (botón masivo del listado): create y update de Clientes. */
    public function inviteAny(User $actor): bool
    {
        return $this->can($actor, 'create') && $this->can($actor, 'update');
    }

    /** "Corregir formato": la última versión está Rechazada y no hay otra en trámite; permiso reverse. */
    public function correctRejected(User $actor, Customer $customer): bool
    {
        return $this->can($actor, 'reverse') && ! $customer->trashed() && $customer->openVersion === null
            && $customer->loadMissing('latestVersion')->latestVersion?->status === CustomerVersionStatus::Rejected;
    }

    /** Verificación: permiso process, cargo verificador (si están configurados) y formato En verificación. */
    public function verify(User $actor, Customer $customer): bool
    {
        return $this->stage($customer) === CustomerVersionStatus::Verification && $this->canVerify($actor);
    }

    /** Verificación del oficial de cumplimiento (principal o suplente) con el formato en Cumplimiento. */
    public function certifyCompliance(User $actor, Customer $customer): bool
    {
        return $this->stage($customer) === CustomerVersionStatus::Compliance && $this->rules->isComplianceOfficer($actor);
    }

    /** Aprobación en el sistema: director o reemplazo vigente del proceso que aprueba (sin permisos de rol). */
    public function approve(User $actor, Customer $customer): bool
    {
        $version = $this->openVersion($customer);

        return $version !== null && $this->rules->canApproveInSystem($version, $actor);
    }

    /** Registrar la firma física de Gerencia (modo "en físico"): permiso process con el formato En aprobación. */
    public function registerPhysicalApproval(User $actor, Customer $customer): bool
    {
        $version = $this->openVersion($customer);

        return $version?->status === CustomerVersionStatus::Approval && $this->can($actor, 'process')
            && $this->rules->approvalIsPhysical($version);
    }

    /**
     * Rechazar: quien actúa en la etapa (verificador, oficial de cumplimiento, aprobador en el sistema o, en la
     * aprobación física, quien procesa clientes).
     */
    public function reject(User $actor, Customer $customer): bool
    {
        return match ($this->stage($customer)) {
            CustomerVersionStatus::Verification => $this->canVerify($actor),
            CustomerVersionStatus::Compliance => $this->rules->isComplianceOfficer($actor),
            CustomerVersionStatus::Approval => $this->approve($actor, $customer) || $this->registerPhysicalApproval($actor, $customer),
            default => false,
        };
    }

    /** Devolver a Borrador un formato en revisión: permiso reverse (anula las firmas). */
    public function returnToDraft(User $actor, Customer $customer): bool
    {
        return $this->can($actor, 'reverse') && (bool) $this->stage($customer)?->isUnderReview();
    }

    /** Ver la información financiera y PEP del formulario (customers-process). */
    public function viewSensitive(User $actor): bool
    {
        return $this->can($actor, 'process');
    }

    /** Permiso process y, si hay cargos verificadores configurados, uno de ellos. */
    private function canVerify(User $actor): bool
    {
        return $this->can($actor, 'process') && $this->rules->canVerifyByPosition($actor);
    }

    /** Formato en trámite del cliente (null si no tiene o el cliente está eliminado). */
    private function openVersion(Customer $customer): ?CustomerVersion
    {
        return $customer->trashed() ? null : $customer->openVersion;
    }

    /** Estado del formato en trámite, o null. */
    private function stage(Customer $customer): ?CustomerVersionStatus
    {
        return $this->openVersion($customer)?->status;
    }
}
