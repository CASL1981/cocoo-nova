<?php

declare(strict_types=1);

namespace Modules\Sales\App\Support;

use App\Enums\ManagementApprovalMode;
use App\Enums\UserStatus;
use App\Models\Process;
use App\Models\User;
use App\Settings\CompanySettings;
use Illuminate\Support\Collection;
use Modules\Sales\App\Enums\CustomerApprover;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * Reglas de quién revisa y aprueba el formato de clientes FO-300-14 / FO-300-36 (nota (*****) del formato).
 *
 * - Verifica quien tenga customers-process y, si Datos de la empresa define cargos verificadores de clientes, uno de
 *   esos cargos (iniciales: Auxiliar y Coordinador de Compras).
 * - Un cliente PEP (todo asociado lo es) pasa después por el oficial de cumplimiento (principal o suplente).
 * - Aprueba UNA firma (CustomerApprover): la Dirección Comercial (director o reemplazo vigente), la Gerencia en los
 *   PEP no asociados y, en los asociados, la Gerencia en nombre del Consejo de Administración con el número y la
 *   fecha del acta.
 * - La firma de Gerencia sigue el modo de Datos de la empresa: en el sistema (aprueba con su contraseña) o en físico
 *   (quien procesa clientes registra la firma en papel y con ese registro el formato queda aprobado).
 *
 * Solo responde preguntas (no escribe): la usan CustomerWorkflow, CustomerPolicy, las pantallas y los avisos.
 */
final class CustomerApprovalRules
{
    public function __construct(private readonly CompanySettings $settings) {}

    /** Quién aprueba la versión: el fijado al enviar o, mientras está en Borrador, el que resultaría hoy. */
    public function approverFor(CustomerVersion $version): CustomerApprover
    {
        $version->loadMissing('customer');

        return $version->approver ?? CustomerApprover::for($version->customer->is_associate, $version->is_pep);
    }

    /** El cargo del usuario le permite verificar clientes (el permiso customers-process se revisa aparte). */
    public function canVerifyByPosition(User $user): bool
    {
        $positions = $this->settings->customerVerifierPositions();

        return $positions === [] || in_array((int) $user->positionId(), $positions, true);
    }

    /** El usuario es el oficial de cumplimiento principal o el suplente. */
    public function isComplianceOfficer(User $user): bool
    {
        return in_array($user->id, $this->settings->complianceOfficerIds(), true);
    }

    /** La aprobación de Gerencia se registra en físico (modo de Datos de la empresa para clientes). */
    public function managementInPhysical(): bool
    {
        return $this->settings->customerManagementApprovalMode() === ManagementApprovalMode::Physical;
    }

    /**
     * La aprobación de esta versión se registra en papel: la firma es de Gerencia (PEP o asociado) y el modo es físico.
     * La de la Dirección Comercial siempre es en el sistema.
     */
    public function approvalIsPhysical(CustomerVersion $version): bool
    {
        return $this->approverFor($version)->isManagement() && $this->managementInPhysical();
    }

    /**
     * El usuario firma la aprobación en el sistema: versión En aprobación que no es de registro físico, y el usuario
     * es director o reemplazo vigente (todas las funciones) del proceso que aprueba (Comercial o Gerencia).
     */
    public function canApproveInSystem(CustomerVersion $version, User $user): bool
    {
        return $version->status === CustomerVersionStatus::Approval
            && ! $this->approvalIsPhysical($version)
            && $this->isProcessApprover($this->approverFor($version)->processName(), $user);
    }

    /**
     * Quienes pueden firmar hoy la aprobación (director y reemplazos vigentes del proceso). Vacío si el proceso no
     * existe o no tiene director ni reemplazo: la pantalla avisa que falta configurarlo.
     *
     * @return list<string>
     */
    public function approverNames(CustomerVersion $version): array
    {
        return Process::named($this->approverFor($version)->processName())?->approverNames() ?? [];
    }

    /**
     * Ids de quienes deben actuar en la etapa actual (para los avisos): verificadores, oficiales de cumplimiento o
     * aprobadores. En la aprobación física, quienes procesan clientes (registran la firma en papel).
     *
     * @return list<int>
     */
    public function actorIdsFor(CustomerVersion $version): array
    {
        $ids = fn (Collection $users): array => array_values($users->map(fn (User $user): int => $user->id)->all());

        return match ($version->status) {
            CustomerVersionStatus::Verification => $ids($this->processUsers()->filter(fn (User $user): bool => $this->canVerifyByPosition($user))),
            CustomerVersionStatus::Compliance => $this->settings->complianceOfficerIds(),
            CustomerVersionStatus::Approval => $this->approvalIsPhysical($version)
                ? $ids($this->processUsers())
                : (Process::named($this->approverFor($version)->processName())?->approverIds() ?? []),
            default => [],
        };
    }

    /**
     * Usuarios activos con customers-process (los que verifican o registran la firma física).
     *
     * @return Collection<int, User>
     */
    private function processUsers(): Collection
    {
        return User::query()->where('status', UserStatus::Active)->permission('customers-process')->get()->toBase();
    }

    /** Director o reemplazo vigente (alcance "todas las funciones") del proceso; false si el proceso no existe. */
    private function isProcessApprover(string $processName, User $user): bool
    {
        return (bool) Process::named($processName)?->isApprover($user);
    }
}
