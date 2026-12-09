<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Support;

use Illuminate\Support\Collection;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Settings\AdministrativeSettings;

/**
 * Alertas por consumo histórico (paso 11, decisiones del 2026-10-24 y 2026-11-24). Informativas: no bloquean (el
 * tope duro es `max_request_quantity`); solo obligan al empleado a justificar en Observación la línea que se pasa.
 *
 * - Consumo de un período: lo aprobado al empleado en esa categoría (estados RequisitionStatus::consumption(), incluidas
 *   las requisiciones iniciales Cerradas del sistema anterior), por artículo.
 * - Promedio mensual: lo consumido en los últimos N períodos anteriores (AdministrativeSettings::consumption_periods)
 *   entre los meses de esos períodos; un período sin pedido cuenta 0.
 * - Esperado = promedio mensual × meses del período de la requisición; alerta `over` si lo pedido supera el esperado
 *   más la tolerancia (`consumption_tolerance_percent`).
 * - Sin historial (requisiciones de la categoría en menos de MIN_HISTORY_PERIODS de esos períodos) no hay alertas.
 * - Artículo no pedido en esos períodos (con historial): `new`, solo informativo.
 * Se calcula al mostrar (no se guarda).
 *
 * Ejemplo: consumption_periods = 3 períodos bimestrales (6 meses), el empleado recibió 12 resmas en total →
 * promedio 12 ÷ 6 = 2 por mes; el período actual es bimestral → esperado 2 × 2 = 4; con tolerancia 25 % el
 * tope es 4 × 1,25 = 5: pedir 6 genera alerta `over` (+50 %), pedir 5 no.
 */
final class RequisitionConsumption
{
    /**
     * Mínimo de períodos (de los analizados) en que el empleado debe tener consumo en la categoría para que haya
     * alertas: con menos historial el promedio no es representativo. Si existen menos períodos anteriores que este
     * valor, basta con tener consumo en todos los que existan.
     */
    public const MIN_HISTORY_PERIODS = 2;

    /** @var array<int, Collection<int, Period>> períodos anteriores por período (caché en memoria por instancia para no repetir la consulta) */
    private array $previous = [];

    public function __construct(private readonly AdministrativeSettings $settings) {}

    /**
     * Revisa las líneas de varias requisiciones (con `items` y `period` cargados). Solo devuelve las líneas con alerta.
     *
     * Omite las requisiciones Cerradas (historial del sistema anterior) y las que no tienen período. Agrupa por
     * período y categoría para consultar el historial una sola vez por grupo, para todos sus empleados.
     *
     * @param  iterable<Requisition>  $requisitions
     * @return array<int, ConsumptionCheck> id de la línea => resultado
     */
    public function check(iterable $requisitions): array
    {
        $groups = [];

        foreach ($requisitions as $requisition) {
            if ($requisition->status !== RequisitionStatus::Closed && $requisition->period !== null) {
                $groups[$requisition->period_id.'|'.$requisition->category][] = $requisition;
            }
        }

        $checks = [];

        foreach ($groups as $group) {
            $first = $group[0];
            $history = $this->history($first->period, $first->category, array_map(fn (Requisition $requisition) => $requisition->user_id, $group));

            foreach ($group as $requisition) {
                foreach ($requisition->items as $item) {
                    $check = $this->judge($history, $requisition, $item->article_id, $item->requested_quantity);

                    if ($check !== null) {
                        $checks[$item->id] = $check;
                    }
                }
            }
        }

        return $checks;
    }

    /**
     * Alertas del consolidado de un período y una categoría (requisiciones aprobadas, en gestión o entregadas), por C.U.,
     * empleado y artículo. También alimentan la hoja ALERTAS del Excel. Ordenadas por C.U., empleado y artículo;
     * el promedio y el esperado solo se informan en las alertas `over` (en `new` van en null).
     *
     * @return list<array{requisition_id: int, number: string, service_point: string, employee: string, code: string, article: string,
     *     unit: string, requested: int, approved: int|null, kind: string, label: string, monthly_average: float|null, expected: float|null,
     *     detail: string, observations: string|null}>
     */
    public function alertsFor(Period $period, string $category): array
    {
        $requisitions = Requisition::query()->where('period_id', $period->id)->where('category', $category)
            ->whereIn('status', [...RequisitionStatus::approvedPendingManagement(), ...RequisitionStatus::managed()])
            ->with(['items.article:id,code,name,unit', 'user:id,name,lastname', 'servicePoint:id,code,abbreviation'])->get()
            ->each(fn (Requisition $requisition) => $requisition->setRelation('period', $period));

        $checks = $this->check($requisitions);
        $alerts = [];

        foreach ($requisitions as $requisition) {
            foreach ($requisition->items as $item) {
                $check = $checks[$item->id] ?? null;

                if ($check === null) {
                    continue;
                }

                $alerts[] = [
                    'requisition_id' => $requisition->id,
                    'number' => $requisition->number(),
                    'service_point' => (string) ($requisition->servicePoint?->abbreviation ?: $requisition->servicePoint?->code),
                    'employee' => (string) $requisition->user?->fullName(),
                    'code' => (string) $item->article?->code,
                    'article' => (string) $item->article?->name,
                    'unit' => (string) $item->article?->unit,
                    'requested' => $item->requested_quantity,
                    'approved' => $item->approved_quantity,
                    'kind' => $check->kind,
                    'label' => $check->label(),
                    'monthly_average' => $check->isOver() ? $check->monthlyAverage : null,
                    'expected' => $check->isOver() ? $check->expected : null,
                    'detail' => $check->detail(),
                    'observations' => $item->observations,
                ];
            }
        }

        usort($alerts, fn (array $a, array $b) => [$a['service_point'], $a['employee'], $a['article']] <=> [$b['service_point'], $b['employee'], $b['article']]);

        return $alerts;
    }

    /**
     * Revisa una línea antes de guardarla (lo que el empleado está pidiendo). Devuelve null si no hay alerta o
     * si la requisición no tiene período.
     */
    public function checkLine(Requisition $requisition, int $articleId, int $quantity): ?ConsumptionCheck
    {
        $requisition->loadMissing('period');

        if ($requisition->period === null) {
            return null;
        }

        return $this->judge($this->history($requisition->period, $requisition->category, [$requisition->user_id]), $requisition, $articleId, $quantity);
    }

    /**
     * Lo consumido por cada empleado en los períodos anteriores al de la requisición.
     *
     * Toma los últimos `consumption_periods` períodos que empiezan antes del de la requisición (mínimo 1 aunque el
     * parámetro sea 0). Suma lo aprobado (aprobado nulo = 0) por empleado y artículo en requisiciones no eliminadas
     * de la misma categoría y en estados de consumo. Devuelve:
     * - periods: cuántos períodos anteriores se analizaron; months: la suma de sus meses (divisor del promedio).
     * - users[id].periods: en cuántos de esos períodos el empleado tuvo líneas; users[id].totals: artículo => total.
     *
     * @param  list<int>  $userIds
     * @return array{periods: int, months: int, users: array<int, array{periods: int, totals: array<int, int>}>}
     */
    private function history(Period $period, string $category, array $userIds): array
    {
        $previous = $this->previous[$period->id] ??= Period::query()->whereDate('starts_on', '<', $period->starts_on->toDateString())
            ->orderByDesc('starts_on')->limit(max(1, $this->settings->consumption_periods))->get(['id', 'months', 'starts_on']);

        if ($previous->isEmpty()) {
            return ['periods' => 0, 'months' => 0, 'users' => []];
        }

        $rows = RequisitionItem::query()
            ->join('administrative_requisitions as requisitions', 'requisitions.id', '=', 'administrative_requisition_items.requisition_id')
            ->whereNull('requisitions.deleted_at')
            ->whereIn('requisitions.user_id', array_unique($userIds))
            ->whereIn('requisitions.period_id', $previous->pluck('id'))
            ->where('requisitions.category', $category)
            ->whereIn('requisitions.status', array_map(fn (RequisitionStatus $status) => $status->value, RequisitionStatus::consumption()))
            ->selectRaw('requisitions.user_id as user_id, requisitions.period_id as period_id, administrative_requisition_items.article_id as article_id, sum(coalesce(administrative_requisition_items.approved_quantity, 0)) as total')
            ->groupBy('requisitions.user_id', 'requisitions.period_id', 'administrative_requisition_items.article_id')
            ->toBase()->get();

        $users = [];

        foreach ($rows->groupBy('user_id') as $userId => $userRows) {
            $totals = [];

            foreach ($userRows as $row) {
                $totals[(int) $row->article_id] = ($totals[(int) $row->article_id] ?? 0) + (int) $row->total;
            }

            $users[(int) $userId] = ['periods' => $userRows->pluck('period_id')->unique()->count(), 'totals' => $totals];
        }

        return ['periods' => $previous->count(), 'months' => (int) $previous->sum('months'), 'users' => $users];
    }

    /**
     * Decide la alerta de una línea:
     * - Sin alerta (null) si el empleado no tiene historial, no hay meses analizados, tuvo consumo en menos períodos
     *   de los exigidos (MIN_HISTORY_PERIODS, o todos los existentes si son menos) o la cantidad es menor que 1.
     * - promedio = total del artículo ÷ meses analizados; esperado = promedio × meses del período (mínimo 1);
     *   tope = esperado × (1 + tolerancia % / 100), con tolerancia negativa tratada como 0.
     * - `new` si nunca recibió el artículo en esos períodos; `over` si lo pedido supera el tope.
     *
     * @param  array{periods: int, months: int, users: array<int, array{periods: int, totals: array<int, int>}>}  $history
     */
    private function judge(array $history, Requisition $requisition, int $articleId, int $quantity): ?ConsumptionCheck
    {
        $user = $history['users'][$requisition->user_id] ?? null;

        if ($user === null || $history['months'] === 0 || $user['periods'] < min(self::MIN_HISTORY_PERIODS, $history['periods']) || $quantity < 1) {
            return null;
        }

        $total = $user['totals'][$articleId] ?? 0;
        $average = $total / $history['months'];
        $expected = $average * max(1, (int) $requisition->period?->months);
        $limit = $expected * (1 + max(0, $this->settings->consumption_tolerance_percent) / 100);

        return match (true) {
            $total === 0 => new ConsumptionCheck(ConsumptionCheck::NEW, $quantity, 0.0, 0.0, 0.0, $history['periods']),
            $quantity > $limit => new ConsumptionCheck(ConsumptionCheck::OVER, $quantity, round($average, 1), round($expected, 1), $limit, $history['periods']),
            default => null,
        };
    }
}
