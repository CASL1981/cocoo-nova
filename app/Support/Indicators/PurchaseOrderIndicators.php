<?php

declare(strict_types=1);

namespace App\Support\Indicators;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Modules\Administrative\App\Enums\PurchaseOrderStatus;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\PurchaseOrder;

/**
 * Indicadores de órdenes de compra y del kardex (pantalla de indicadores del proceso Administrativo, 2026-12-14).
 * Aprobadas y valor = órdenes aprobadas en el período, sin las anuladas (valor con IVA).
 */
final class PurchaseOrderIndicators
{
    public const LIST_LIMIT = 10;

    public function __construct(private readonly IndicatorPeriod $period) {}

    /**
     * Cifras con el comparativo del período anterior en aprobadas y valor.
     *
     * @return array<string, int|null>
     */
    public function summary(): array
    {
        $approved = $this->approvedIn($this->period)->count();
        $approvedBefore = $this->approvedIn($this->period->previous())->count();
        $amount = (int) $this->approvedIn($this->period)->sum('total');
        $amountBefore = (int) $this->approvedIn($this->period->previous())->sum('total');

        return [
            'draft' => PurchaseOrder::query()->where('status', PurchaseOrderStatus::Draft)->count(),
            'to_approve' => PurchaseOrder::query()->where('status', PurchaseOrderStatus::Reviewed)->count(),
            'to_receive' => $this->toReceive()->count(),
            'approved' => $approved,
            'approved_change' => IndicatorPeriod::change($approved, $approvedBefore),
            'amount' => $amount,
            'amount_change' => IndicatorPeriod::change($amount, $amountBefore),
            'received' => $this->approvedIn($this->period)->where('status', PurchaseOrderStatus::Received)->count(),
            'shortages' => $this->approvedIn($this->period)->where('status', PurchaseOrderStatus::ClosedWithShortages)->count(),
        ];
    }

    /**
     * Valor aprobado en el período por proveedor (los 8 de mayor valor; barras horizontales).
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function amountByProvider(): array
    {
        $rows = $this->approvedIn($this->period)->selectRaw('provider_name, sum(total) as amount')
            ->groupBy('provider_name')->orderByDesc('amount')->limit(8)->pluck('amount', 'provider_name');

        return ['labels' => array_values(array_map('strval', $rows->keys()->all())), 'values' => array_values(array_map('intval', $rows->values()->all()))];
    }

    /**
     * Lista de acción: órdenes revisadas que esperan aprobación, de la más antigua.
     *
     * @return list<array{id: int, number: string, provider: string, total: int, days: int}>
     */
    public function toApproveList(): array
    {
        return $this->orderList(PurchaseOrder::query()->where('status', PurchaseOrderStatus::Reviewed)->orderBy('reviewed_at'), 'reviewed_at');
    }

    /**
     * Lista de acción: órdenes aprobadas o enviadas que no se han recibido completas, de la más antigua.
     *
     * @return list<array{id: int, number: string, provider: string, total: int, days: int}>
     */
    public function toReceiveList(): array
    {
        return $this->orderList($this->toReceive()->orderBy('approved_at'), 'approved_at');
    }

    /** Artículos de inventario activos (con kardex). */
    public static function stockedArticles(): int
    {
        return Article::query()->where('is_stocked', true)->where('status', 'active')->count();
    }

    /**
     * Lista de acción del kardex: artículos activos con el saldo en el mínimo o por debajo, primero los de menor saldo.
     *
     * @return list<array{id: int, code: string, name: string, stock: int, min: int}>
     */
    public static function belowMinimumList(): array
    {
        return array_values(self::belowMinimum()->orderBy('stock_quantity')->orderBy('name')->limit(self::LIST_LIMIT)->get()
            ->map(fn (Article $article): array => [
                'id' => $article->id, 'code' => $article->code, 'name' => $article->name,
                'stock' => (int) $article->stock_quantity, 'min' => (int) $article->min_stock,
            ])->all());
    }

    public static function belowMinimumCount(): int
    {
        return self::belowMinimum()->count();
    }

    /** @return Builder<Article> */
    private static function belowMinimum(): Builder
    {
        return Article::query()->where('is_stocked', true)->where('status', 'active')->whereNotNull('min_stock')->whereColumn('stock_quantity', '<=', 'min_stock');
    }

    /** @return Builder<PurchaseOrder> */
    private function approvedIn(IndicatorPeriod $period): Builder
    {
        return PurchaseOrder::query()
            ->whereNotIn('status', [PurchaseOrderStatus::Voided, PurchaseOrderStatus::Draft, PurchaseOrderStatus::Reviewed])
            ->whereBetween('approved_at', [$period->from, $period->to]);
    }

    /** @return Builder<PurchaseOrder> */
    private function toReceive(): Builder
    {
        return PurchaseOrder::query()->whereIn('status', [PurchaseOrderStatus::Approved, PurchaseOrderStatus::Sent, PurchaseOrderStatus::PartiallyReceived]);
    }

    /**
     * @param  Builder<PurchaseOrder>  $query
     * @return list<array{id: int, number: string, provider: string, total: int, days: int}>
     */
    private function orderList(Builder $query, string $dateColumn): array
    {
        return array_values($query->limit(self::LIST_LIMIT)->get()->map(fn (PurchaseOrder $order): array => [
            'id' => $order->id,
            'number' => $order->displayNumber(),
            'provider' => $order->provider_name,
            'total' => (int) $order->total,
            'days' => (int) CarbonImmutable::parse($order->getAttribute($dateColumn) ?? $order->getAttribute('created_at'))->diffInDays(CarbonImmutable::today()),
        ])->all());
    }
}
