<?php

declare(strict_types=1);

namespace App\Support\Indicators;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Delivery;
use Modules\Administrative\App\Models\Requisition;

/**
 * Indicadores de requisiciones (pantalla de indicadores del proceso Administrativo, 2026-12-14).
 *
 * Realizadas = enviadas en el período (submitted_at), incluidas las Cerradas del sistema anterior; cumplidas =
 * recibidas (con o sin novedad) más las Cerradas; % de cumplimiento = cumplidas / (realizadas − rechazadas).
 */
final class RequisitionIndicators
{
    public const LIST_LIMIT = 10;

    public function __construct(private readonly IndicatorPeriod $period) {}

    /**
     * Cifras del período con su comparativo frente al anterior.
     *
     * @return array<string, int|null>
     */
    public function summary(): array
    {
        $current = $this->countsIn($this->period);
        $previous = $this->countsIn($this->period->previous());
        $data = [];

        foreach ($current as $key => $value) {
            $data[$key] = $value;
            $data[$key.'_change'] = $value === null || $previous[$key] === null ? null : IndicatorPeriod::change($value, $previous[$key]);
        }

        $data['fulfillment_previous'] = $previous['fulfillment'];
        $data['unconfirmed_deliveries'] = Delivery::query()->whereNull('received_at')->count();
        $data['awaiting_review'] = Requisition::query()->where('status', RequisitionStatus::Submitted)->count();

        return $data;
    }

    /**
     * Realizadas y cumplidas por mes de envío en el año del período (barras).
     *
     * @return array{labels: list<string>, made: list<int>, fulfilled: list<int>}
     */
    public function byMonth(): array
    {
        $year = new IndicatorPeriod($this->period->year, 0);
        $made = array_fill(0, 12, 0);
        $fulfilled = array_fill(0, 12, 0);

        foreach ($this->submittedIn($year)->get(['submitted_at', 'status']) as $requisition) {
            $index = $requisition->submitted_at->month - 1;
            $made[$index]++;

            if (in_array($requisition->status, self::fulfilledStatuses(), true)) {
                $fulfilled[$index]++;
            }
        }

        $labels = array_map(fn (int $month): string => ucfirst(rtrim(CarbonImmutable::create($this->period->year, $month)->translatedFormat('M'), '.')), range(1, 12));

        return ['labels' => $labels, 'made' => array_values($made), 'fulfilled' => array_values($fulfilled)];
    }

    /**
     * Requisiciones realizadas en el período por C.U. (las 10 con más; barras horizontales).
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function byServicePoint(): array
    {
        $rows = $this->submittedIn($this->period)
            ->leftJoin('service_points', 'service_points.id', '=', 'administrative_requisitions.service_point_id')
            ->selectRaw("coalesce(service_points.name, 'Sin C.U.') as label, count(*) as total")
            ->groupBy('label')->orderByDesc('total')->limit(10)->pluck('total', 'label');

        return ['labels' => array_values(array_map('strval', $rows->keys()->all())), 'values' => array_values(array_map('intval', $rows->values()->all()))];
    }

    /**
     * Requisiciones realizadas en el período por categoría (dona).
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function byCategory(): array
    {
        $rows = $this->submittedIn($this->period)->selectRaw('category, count(*) as total')->groupBy('category')->orderBy('category')->pluck('total', 'category');

        return ['labels' => array_values(array_map('strval', $rows->keys()->all())), 'values' => array_values(array_map('intval', $rows->values()->all()))];
    }

    /**
     * Lista de acción: entregas sin recibido, de la más antigua a la más reciente.
     *
     * @return list<array{id: int, number: string, employee: string, date: string, days: int}>
     */
    public function unconfirmedList(): array
    {
        return array_values(Delivery::query()->whereNull('received_at')->whereHas('requisition')
            ->with('requisition.user')->orderBy('delivered_on')->limit(self::LIST_LIMIT)->get()
            ->map(fn (Delivery $delivery): array => [
                'id' => $delivery->requisition->id,
                'number' => $delivery->requisition->number(),
                'employee' => $delivery->requisition->user->fullName(),
                'date' => $delivery->delivered_on->format('Y-m-d'),
                'days' => (int) $delivery->delivered_on->diffInDays(CarbonImmutable::today()),
            ])->all());
    }

    /**
     * Lista de acción: requisiciones enviadas sin revisar, de la más antigua a la más reciente.
     *
     * @return list<array{id: int, number: string, employee: string, date: string, days: int}>
     */
    public function awaitingReviewList(): array
    {
        return array_values(Requisition::query()->where('status', RequisitionStatus::Submitted)
            ->with('user')->orderBy('submitted_at')->limit(self::LIST_LIMIT)->get()
            ->map(fn (Requisition $requisition): array => [
                'id' => $requisition->id,
                'number' => $requisition->number(),
                'employee' => $requisition->user->fullName(),
                'date' => (string) $requisition->submitted_at?->format('Y-m-d'),
                'days' => (int) $requisition->submitted_at?->diffInDays(CarbonImmutable::today()),
            ])->all());
    }

    /** @return list<RequisitionStatus> */
    private static function fulfilledStatuses(): array
    {
        return [RequisitionStatus::Received, RequisitionStatus::ReceivedWithIssue, RequisitionStatus::Closed];
    }

    /** @return Builder<Requisition> */
    private function submittedIn(IndicatorPeriod $period): Builder
    {
        return Requisition::query()->whereBetween('administrative_requisitions.submitted_at', [$period->from, $period->to]);
    }

    /** @return array<string, int|null> */
    private function countsIn(IndicatorPeriod $period): array
    {
        /** @var Collection<string, int> $counts */
        $counts = $this->submittedIn($period)->selectRaw('status, count(*) as total')->groupBy('status')
            ->pluck('total', 'status')->map(fn ($total): int => (int) $total);
        $count = fn (RequisitionStatus ...$statuses): int => array_sum(array_map(fn (RequisitionStatus $status): int => $counts[$status->value] ?? 0, $statuses));
        $made = (int) $counts->sum();
        $rejected = $count(RequisitionStatus::Rejected);
        $fulfilled = $count(...self::fulfilledStatuses());

        return [
            'made' => $made,
            'fulfilled' => $fulfilled,
            'fulfillment' => $made - $rejected > 0 ? (int) round($fulfilled / ($made - $rejected) * 100) : null,
            'rejected' => $rejected,
            'received_with_issue' => $count(RequisitionStatus::ReceivedWithIssue),
            'closed' => $count(RequisitionStatus::Closed),
            'approved' => $count(...RequisitionStatus::approvedPendingManagement()),
            'in_management' => $count(RequisitionStatus::InManagement, RequisitionStatus::PartiallyDelivered, RequisitionStatus::Delivered),
        ];
    }
}
