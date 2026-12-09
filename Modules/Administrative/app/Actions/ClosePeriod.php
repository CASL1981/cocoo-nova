<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Enums\PeriodStatus;
use Modules\Administrative\App\Enums\RequisitionLogAction;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionLog;

/**
 * Cierre manual de un período (decisión del 2026-12-09): Administrativa lo cierra con un botón cuando termina las
 * entregas. Un período Cerrado solo se consulta: no admite requisiciones extraordinarias, devoluciones a borrador ni
 * prórrogas (Period::isClosed()). Las entregas ya registradas se pueden seguir confirmando.
 */
final class ClosePeriod
{
    /**
     * Estados que impiden cerrar: hay algo por revisar o por entregar.
     *
     * @return list<RequisitionStatus>
     */
    public static function blockingStatuses(): array
    {
        return [RequisitionStatus::Submitted, RequisitionStatus::Approved, RequisitionStatus::Adjusted,
            RequisitionStatus::InManagement, RequisitionStatus::PartiallyDelivered];
    }

    /**
     * Cierra el período. Los Borradores que queden (extraordinarias o devueltas después del corte) pasan a
     * "No enviada" con su registro en el historial.
     *
     * @return int borradores marcados como No enviada
     *
     * @throws ValidationException si ya está cerrado, no ha pasado el corte o tiene requisiciones por revisar o
     *                             por entregar (enviadas, aprobadas, en gestión o entregadas parcialmente)
     */
    public function close(Period $period): int
    {
        if ($period->isClosed()) {
            throw ValidationException::withMessages(['period' => "El período {$period->name} ya está cerrado."]);
        }

        if (! CarbonImmutable::today()->greaterThan($period->cutoff_on)) {
            throw ValidationException::withMessages(['period' => "El período {$period->name} aún recibe requisiciones: se cierra después del corte."]);
        }

        $pending = $period->requisitions()->whereIn('status', self::blockingStatuses())->count();

        if ($pending > 0) {
            throw ValidationException::withMessages(['period' => "El período {$period->name} tiene {$pending} requisición(es) por revisar o por entregar: termínalas antes de cerrarlo."]);
        }

        return DB::transaction(function () use ($period): int {
            $drafts = $period->requisitions()->where('status', RequisitionStatus::Draft)->pluck('id');

            Requisition::query()->whereKey($drafts)->update(['status' => RequisitionStatus::NotSubmitted]);

            foreach ($drafts as $id) {
                RequisitionLog::query()->create(['requisition_id' => $id, 'action' => RequisitionLogAction::MarkedNotSubmitted,
                    'comment' => 'Período cerrado.']);
            }

            $period->update(['status' => PeriodStatus::Closed]);

            return $drafts->count();
        });
    }

    /**
     * Reabre un período cerrado: vuelve a En gestión si alguna de sus requisiciones ya inició la gestión, o a Abierto
     * si no. Las requisiciones marcadas No enviada al cerrar siguen No enviada.
     *
     * @throws ValidationException si el período no está cerrado
     */
    public function reopen(Period $period): void
    {
        if (! $period->isClosed()) {
            throw ValidationException::withMessages(['period' => "El período {$period->name} no está cerrado."]);
        }

        $managed = $period->requisitions()->whereIn('status', RequisitionStatus::managed())->exists();

        $period->update(['status' => $managed ? PeriodStatus::Management : PeriodStatus::Open]);
    }
}
