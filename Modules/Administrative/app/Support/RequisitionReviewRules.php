<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Support;

use App\Enums\Status;
use App\Enums\UserStatus;
use App\Models\Process;
use App\Models\ProcessSubstitution;
use App\Models\User;
use App\Support\BusinessDays;
use App\Support\PermissionCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Settings\AdministrativeSettings;

/**
 * Quién revisa cada requisición y a quién se avisa (decisiones del usuario del 2026-11-19).
 *
 * - Proceso revisor: el del empleado; si el empleado es el director titular de su proceso, Gerencia.
 * - Revisan el director titular del proceso revisor y sus reemplazos vigentes con alcance "Todas las
 *   funciones" o "Solo requisiciones" (ej. Financiero por Gerencia), nunca el propio solicitante.
 * - "Administrativa" actúa por permiso (supply-periods-process); los avisos le llegan a quien además tenga un
 *   cargo de AdministrativeSettings::manager_positions (vacío = todos los que tengan el permiso).
 */
final class RequisitionReviewRules
{
    public function __construct(
        private readonly AdministrativeSettings $settings,
        private readonly BusinessDays $businessDays,
    ) {}

    /**
     * Proceso cuyo director revisa las requisiciones del empleado (null si no tiene proceso).
     *
     * Si el empleado es el director titular de su proceso (y ese proceso no es Gerencia), revisa Gerencia; si Gerencia
     * no existe, se queda en su propio proceso (lo revisarían sus reemplazos). El director de Gerencia queda en
     * Gerencia y, como nunca revisa lo suyo, solo lo revisan los reemplazos de Gerencia.
     */
    public function reviewProcessFor(User $employee): ?Process
    {
        $process = $employee->process_id === null ? null : Process::query()->find($employee->process_id);

        if ($process !== null && $process->director_id === $employee->id && $process->name !== Process::GENERAL_MANAGEMENT) {
            return Process::named(Process::GENERAL_MANAGEMENT) ?? $process;
        }

        return $process;
    }

    /**
     * Usuarios activos que pueden revisar la requisición hoy (sin el solicitante).
     *
     * Usa el proceso revisor fijado al enviar (`review_process_id`), no el proceso actual del empleado. Incluye a los
     * reemplazos con alcance "Todas las funciones" y "Solo requisiciones". Sin proceso revisor: lista vacía.
     *
     * @return list<int>
     */
    public function approverIds(Requisition $requisition): array
    {
        $process = $requisition->review_process_id === null ? null : Process::query()->find($requisition->review_process_id);

        if ($process === null) {
            return [];
        }

        return array_values(array_filter($process->approverIds(forRequisitions: true), fn (int $id): bool => $id !== $requisition->user_id));
    }

    /**
     * Los mismos aprobadores de approverIds() como modelos (destinatarios de los avisos de revisión).
     *
     * @return Collection<int, User>
     */
    public function approvers(Requisition $requisition): Collection
    {
        return User::query()->whereKey($this->approverIds($requisition))->get();
    }

    /** El usuario puede revisar hoy esta requisición (director o reemplazo vigente del proceso revisor, no el solicitante). */
    public function isApprover(User $user, Requisition $requisition): bool
    {
        return in_array($user->id, $this->approverIds($requisition), true);
    }

    /**
     * Procesos activos cuyas requisiciones revisa el usuario hoy: es su director o un reemplazo vigente que
     * cubre requisiciones.
     *
     * @return list<int>
     */
    public function reviewableProcessIds(User $user): array
    {
        $bySubstitution = ProcessSubstitution::query()->activeOn()->covering(true)->where('substitute_id', $user->id)->pluck('process_id');

        return array_values(Process::query()->active()
            ->where(fn ($query) => $query->where('director_id', $user->id)->orWhereIn('id', $bySubstitution))
            ->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    /** El usuario revisa requisiciones de algún proceso (bandeja "Revisar requisiciones"). */
    public function reviewsAnyProcess(User $user): bool
    {
        return $user->status === UserStatus::Active && $this->reviewableProcessIds($user) !== [];
    }

    /**
     * Administrativa que recibe los avisos: usuarios activos con supply-periods-process y, si se configuraron,
     * con uno de los cargos que gestionan las requisiciones.
     *
     * @return Collection<int, User>
     */
    public function managers(): Collection
    {
        $positions = $this->settings->managerPositionIds();

        return User::query()
            ->permission(PermissionCatalog::permissionName('supply-periods', 'process'))
            ->where('status', UserStatus::Active)
            // El cargo es el del empleado enlazado (hr_employees.user_id): un usuario sin empleado no tiene cargo.
            ->when($positions !== [], fn ($query) => $query->whereHas('employee', fn ($employee) => $employee->whereIn('position_id', $positions)))
            ->get();
    }

    /** El usuario es de Administrativa para los avisos (misma regla de managers(), sin consultar a todos). */
    public function isManager(User $user): bool
    {
        $positions = $this->settings->managerPositionIds();

        return $user->status === UserStatus::Active
            && $user->can(PermissionCatalog::permissionName('supply-periods', 'process'))
            && ($positions === [] || in_array($user->positionId(), $positions, true));
    }

    /**
     * Fecha límite de revisión al enviar: la del período, o los días hábiles de revisión contados desde el envío
     * si eso es posterior (extraordinarias o reenvíos después del corte).
     *
     * Plazo = máx(plazo del período, fecha de envío + `review_business_days` días hábiles), con mínimo 1 día hábil
     * aunque el parámetro sea 0. Los días hábiles excluyen domingos, festivos y (según Datos de la empresa) sábados.
     * Ej.: plazo del período 15/10/2026, envío el lunes 19/10/2026 con 3 días hábiles → jueves 22/10/2026.
     */
    public function deadlineFor(Period $period, CarbonImmutable $submittedOn): CarbonImmutable
    {
        $fromSubmission = $this->businessDays->addBusinessDays($submittedOn, max(1, $this->settings->review_business_days));

        return $fromSubmission->greaterThan($period->review_deadline_on) ? $fromSubmission : $period->review_deadline_on;
    }

    /** Proceso activo por id (para validar las prórrogas); null si no existe o está inactivo. */
    public static function activeProcess(int $id): ?Process
    {
        return Process::query()->where('status', Status::Active)->find($id);
    }
}
