<?php

declare(strict_types=1);

namespace App\Support\Indicators;

use App\Enums\Status;
use App\Models\ServicePoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Pharmacy\App\Enums\NewProductStatus;
use Modules\Pharmacy\App\Enums\PendingItemStatus;
use Modules\Pharmacy\App\Enums\PendingStatus;
use Modules\Pharmacy\App\Models\NewProduct;
use Modules\Pharmacy\App\Models\Pending;
use Modules\Pharmacy\App\Models\PendingItem;
use Modules\Pharmacy\App\Models\StockOut;

/**
 * Indicadores del proceso Farmacia (pantalla de indicadores, 2026-12-14).
 *
 * Por enviar = ítems asignables (PendingItem::assignable(): Sin revisión, Pendiente o Parcial de pendientes
 * Terminados); unidades por enviar = cantidad − enviado. Cumplidos del período = ítems Cumplidos con fecha de envío en
 * el período; días promedio = promedio de number_day de esos ítems (menos es mejor).
 */
final class PharmacyIndicators
{
    public const LIST_LIMIT = 10;

    public function __construct(private readonly IndicatorPeriod $period, private readonly User $user) {}

    /**
     * Cifras con el comparativo del período anterior en registrados, cumplidos y días promedio.
     *
     * @return array<string, int|null>
     */
    public function summary(): array
    {
        $previous = $this->period->previous();
        $registered = $this->registeredIn($this->period);
        $registeredBefore = $this->registeredIn($previous);
        $fulfilled = $this->fulfilledIn($this->period)->count();
        $fulfilledBefore = $this->fulfilledIn($previous)->count();
        $days = $this->averageDays($this->period);
        $daysBefore = $this->averageDays($previous);

        return [
            'active_pendings' => Pending::query()->visibleTo($this->user)->where('status', PendingStatus::Active)->count(),
            'items_to_send' => PendingItem::query()->assignable()->count(),
            'units_to_send' => (int) PendingItem::query()->assignable()->sum(DB::raw('quantity - coalesce(send_quantity, 0)')),
            'registered' => $registered,
            'registered_change' => IndicatorPeriod::change($registered, $registeredBefore),
            'fulfilled' => $fulfilled,
            'fulfilled_change' => IndicatorPeriod::change($fulfilled, $fulfilledBefore),
            'average_days' => $days,
            'average_days_change' => $days === null || $daysBefore === null ? null : IndicatorPeriod::change($days, $daysBefore),
            'out_of_stock_items' => PendingItem::query()->where('status', PendingItemStatus::OutOfStock)->whereBetween('created_at', [$this->period->from, $this->period->to])->count(),
            'stock_outs' => StockOut::query()->where('status', Status::Active)->count(),
            'new_products_open' => NewProduct::query()->whereIn('status', [NewProductStatus::Unassigned, NewProductStatus::Partial])->count(),
        ];
    }

    /**
     * Ítems por enviar por sede destino (las 12 con más; barras).
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function toSendByServicePoint(): array
    {
        // Sin join: el scope assignable() filtra por status sin calificar la tabla.
        $rows = PendingItem::query()->assignable()->selectRaw('destination_code, count(*) as total')
            ->groupBy('destination_code')->orderByDesc('total')->limit(12)->pluck('total', 'destination_code');
        $names = ServicePoint::query()->whereIn('code', $rows->keys())->pluck('abbreviation', 'code');
        $labels = [];
        $values = [];

        foreach ($rows as $code => $total) {
            $labels[] = (string) ($names[$code] ?? $code);
            $values[] = (int) $total;
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /**
     * Estado de los ítems registrados en el período (dona).
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function itemsByStatus(): array
    {
        $counts = PendingItem::query()->whereBetween('created_at', [$this->period->from, $this->period->to])
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $labels = [];
        $values = [];

        foreach (PendingItemStatus::cases() as $status) {
            $labels[] = $status->label();
            $values[] = (int) ($counts[$status->value] ?? 0);
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /**
     * Ítems cumplidos por mes de envío en el año del período (barras).
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function fulfilledByMonth(): array
    {
        $values = array_fill(0, 12, 0);

        foreach ($this->fulfilledIn(new IndicatorPeriod($this->period->year, 0))->pluck('date_send') as $date) {
            $values[CarbonImmutable::parse($date)->month - 1]++;
        }

        $labels = array_map(fn (int $month): string => ucfirst(rtrim(CarbonImmutable::create($this->period->year, $month)->translatedFormat('M'), '.')), range(1, 12));

        return ['labels' => $labels, 'values' => array_values($values)];
    }

    /**
     * Lista de acción: ítems por enviar más antiguos.
     *
     * @return list<array{pending_id: int, product: string, destination: string, units: int, days: int}>
     */
    public function oldestToSendList(): array
    {
        $items = PendingItem::query()->assignable()->orderBy('created_at')->limit(self::LIST_LIMIT)->get();
        $names = $this->servicePointNames($items->pluck('destination_code')->all());

        return array_values($items
            ->map(fn (PendingItem $item): array => [
                'pending_id' => (int) $item->pending_id,
                'product' => $item->generic_name,
                'destination' => $names[$item->destination_code] ?? $item->destination_code,
                'units' => (int) $item->quantity - (int) $item->send_quantity,
                'days' => (int) $item->created_at->diffInDays(CarbonImmutable::today()),
            ])->all());
    }

    /**
     * Lista de acción: solicitudes de productos nuevos sin asignar o parciales, de la más antigua.
     *
     * @return list<array{product: string, destination: string, status: string, days: int}>
     */
    public function openNewProductsList(): array
    {
        $products = NewProduct::query()->whereIn('status', [NewProductStatus::Unassigned, NewProductStatus::Partial])
            ->orderBy('created_at')->limit(self::LIST_LIMIT)->get();
        $names = $this->servicePointNames($products->pluck('destination_code')->all());

        return array_values($products
            ->map(fn (NewProduct $product): array => [
                'product' => $product->product_name,
                'destination' => $names[$product->destination_code] ?? $product->destination_code,
                'status' => $product->status->label(),
                'days' => (int) $product->created_at->diffInDays(CarbonImmutable::today()),
            ])->all());
    }

    /**
     * Abreviatura de las sedes por código (las listas muestran la abreviatura, como el consolidado).
     *
     * @param  array<int, mixed>  $codes
     * @return array<string, string>
     */
    private function servicePointNames(array $codes): array
    {
        return ServicePoint::query()->whereIn('code', array_unique($codes))->pluck('abbreviation', 'code')
            ->mapWithKeys(fn ($abbreviation, $code): array => [(string) $code => (string) $abbreviation])->all();
    }

    private function registeredIn(IndicatorPeriod $period): int
    {
        return PendingItem::query()->whereBetween('created_at', [$period->from, $period->to])->count();
    }

    /** @return Builder<PendingItem> */
    private function fulfilledIn(IndicatorPeriod $period): Builder
    {
        return PendingItem::query()->where('status', PendingItemStatus::Fulfilled)->whereBetween('date_send', [$period->from->toDateString(), $period->to->toDateString()]);
    }

    private function averageDays(IndicatorPeriod $period): ?int
    {
        $average = $this->fulfilledIn($period)->whereNotNull('number_day')->avg('number_day');

        return $average === null ? null : (int) round((float) $average);
    }
}
