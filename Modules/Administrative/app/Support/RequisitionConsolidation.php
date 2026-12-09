<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Support;

use App\Models\ServicePoint;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Administrative\App\Actions\RequisitionManagement;
use Modules\Administrative\App\Enums\PurchaseOrderStatus;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\DeliveryItem;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\PriceListItem;
use Modules\Administrative\App\Models\PurchaseOrderSource;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;

/**
 * Consolidado de las requisiciones aprobadas de un período y una categoría (paso 9): artículo × C.U.
 *
 * - Antes de iniciar la gestión es una vista previa: lo que saldría del inventario se calcula con el saldo
 *   disponible de hoy (RequisitionManagement::availableStock).
 * - Después, cada línea ya tiene congeladas sus cantidades de inventario y de compra, y se suman tal cual.
 * - Precio vigente de la lista del proveedor del artículo (antes de IVA); el valor a comprar incluye el IVA.
 * Lo usan la pantalla del consolidado y su Excel (RequisitionConsolidationExport).
 */
final class RequisitionConsolidation
{
    public function __construct(
        private readonly RequisitionManagement $management,
        private readonly PurchaseOrderRules $orders,
    ) {}

    /**
     * Arma el consolidado de un período y una categoría.
     *
     * Toma las líneas con cantidad aprobada mayor que 0 de requisiciones aprobadas pendientes de gestión o ya en
     * gestión. Devuelve:
     * - servicePoints: id del C.U. => abreviatura (o código si no tiene), ordenados por código; incluye C.U.
     *   eliminados para no perder columnas de requisiciones ya hechas. Son las columnas de la tabla.
     * - rows: una fila por artículo (ordenadas por nombre) con su detalle (ver row()) y su estado (ver status()).
     *   El precio es el vigente HOY en la lista del proveedor del artículo.
     * - approved / pending / managed: conteo de requisiciones del período y la categoría que están aprobadas sin
     *   gestión, enviadas sin revisar y en gestión (para los avisos y botones de la pantalla).
     *
     * @return array{
     *     servicePoints: array<int, string>,
     *     rows: list<array{article_id: int, code: string, name: string, unit: string, provider: string|null,
     *         quantities: array<int, int>, total: int, stock: int|null, from_stock: int, to_purchase: int,
     *         unit_price: float|null, vat_rate: float|null, unit_vat: int|null, purchase_subtotal: int|null, purchase_vat: int|null,
     *         purchase_value: int|null, status: string, status_class: string, status_detail: string|null}>,
     *     approved: int, pending: int, managed: int
     * }
     */
    public function for(Period $period, string $category): array
    {
        $items = RequisitionItem::query()
            ->whereHas('requisition', fn ($query) => $query->where('period_id', $period->id)->where('category', $category)
                ->whereIn('status', [...RequisitionStatus::approvedPendingManagement(), ...RequisitionStatus::managed()]))
            ->where('approved_quantity', '>', 0)
            ->with(['requisition:id,status,service_point_id', 'article:id,code,name,unit,is_stocked,stock_quantity,preferred_provider_id',
                'article.preferredProvider:id,name'])
            ->get();

        $servicePointIds = $items->map(fn (RequisitionItem $item) => $item->requisition?->service_point_id)->filter()->unique();
        $servicePoints = ServicePoint::query()->withTrashed()->whereKey($servicePointIds)->orderBy('code')->get()
            ->mapWithKeys(fn (ServicePoint $point) => [$point->id => $point->abbreviation ?: $point->code])->all();

        $byArticle = $items->groupBy('article_id');
        $articles = Article::query()->withTrashed()->whereKey($byArticle->keys())->with('preferredProvider:id,name')->orderBy('name')->get();
        $available = $this->management->availableStock($articles->pluck('id'));
        $prices = PriceListItem::currentFor($articles, CarbonImmutable::today());

        $open = $this->orders->openOrdered($items->pluck('id'));
        $orderNumbers = $this->openOrderNumbers($items->pluck('id'));
        $receipts = $this->receipts($items->pluck('id'));
        $rows = [];

        foreach ($articles as $article) {
            $group = $byArticle->get($article->id, collect());
            $rows[] = [
                ...$this->row($article, $group, $servicePoints, $available[$article->id] ?? 0, $prices->get($article->id)),
                ...$this->status($group, $open, $orderNumbers[$article->id] ?? [], $receipts),
            ];
        }

        $requisitions = Requisition::query()->where('period_id', $period->id)->where('category', $category);

        return [
            'servicePoints' => $servicePoints,
            'rows' => $rows,
            'approved' => (clone $requisitions)->whereIn('status', RequisitionStatus::approvedPendingManagement())->count(),
            'pending' => (clone $requisitions)->where('status', RequisitionStatus::Submitted)->count(),
            'managed' => (clone $requisitions)->whereIn('status', RequisitionStatus::managed())->count(),
        ];
    }

    /**
     * Fila de un artículo: cantidades por C.U., lo que sale del inventario y lo que se compra.
     *
     * Cálculos (las líneas "gestionadas" son las de requisiciones con la gestión iniciada; las demás son vista previa):
     * - quantities[C.U.] = suma de lo aprobado de las líneas de ese C.U.; total = suma de lo aprobado de todas.
     * - Vista previa: de inventario = mín(aprobado sin gestionar, saldo disponible hoy) si el artículo maneja kardex,
     *   0 si no; el resto se compra.
     * - from_stock = inventario congelado de las gestionadas (stock_quantity) + inventario de la vista previa.
     * - to_purchase = compra congelada de las gestionadas (purchase_quantity) + (aprobado sin gestionar − inventario
     *   de la vista previa). Ej.: 30 aprobadas sin gestionar, 12 disponibles → 12 de inventario y 18 a comprar.
     * - stock = saldo actual del kardex (null si el artículo no maneja inventario).
     * - Valores de compra con purchaseAmounts() sobre to_purchase; todos en null si el artículo no tiene precio vigente.
     *
     * @param  Collection<int, RequisitionItem>  $group
     * @param  array<int, string>  $servicePoints
     * @return array{article_id: int, code: string, name: string, unit: string, provider: string|null,
     *     quantities: array<int, int>, total: int, stock: int|null, from_stock: int, to_purchase: int,
     *     unit_price: float|null, vat_rate: float|null, unit_vat: int|null, purchase_subtotal: int|null, purchase_vat: int|null,
     *     purchase_value: int|null}
     */
    private function row(Article $article, Collection $group, array $servicePoints, int $available, ?PriceListItem $price): array
    {
        $managed = $group->filter(fn (RequisitionItem $item) => (bool) $item->requisition?->status->isManaged());
        $previewTotal = (int) $group->reject(fn (RequisitionItem $item) => (bool) $item->requisition?->status->isManaged())->sum('approved_quantity');
        $previewStock = $article->is_stocked ? min($previewTotal, $available) : 0;
        $toPurchase = (int) $managed->sum('purchase_quantity') + $previewTotal - $previewStock;

        $quantities = array_fill_keys(array_keys($servicePoints), 0);

        foreach ($group as $item) {
            $point = $item->requisition?->service_point_id;

            if ($point !== null && isset($quantities[$point])) {
                $quantities[$point] += (int) $item->approved_quantity;
            }
        }

        $unitPrice = $price !== null ? (float) $price->unit_price : null;
        $vatRate = $price !== null ? (float) $price->vat_rate : null;
        $amounts = $price !== null ? self::purchaseAmounts($toPurchase, (string) $price->unit_price, (string) $price->vat_rate) : null;

        return [
            'article_id' => $article->id,
            'code' => $article->code,
            'name' => $article->name,
            'unit' => $article->unit,
            'provider' => $article->preferredProvider?->name,
            'quantities' => $quantities,
            'total' => (int) $group->sum('approved_quantity'),
            'stock' => $article->is_stocked ? $article->stock_quantity : null,
            'from_stock' => (int) $managed->sum('stock_quantity') + $previewStock,
            'to_purchase' => $toPurchase,
            'unit_price' => $unitPrice,
            'vat_rate' => $vatRate,
            'unit_vat' => $amounts['unit_vat'] ?? null,
            'purchase_subtotal' => $amounts['subtotal'] ?? null,
            'purchase_vat' => $amounts['vat'] ?? null,
            'purchase_value' => $amounts['total'] ?? null,
        ];
    }

    /**
     * Estado del artículo en el período, desde sus líneas de requisición (decisión del 2026-11-23). Prioridad: lo que
     * falta pedir (Por comprar: sin orden de compra vigente, ej. una línea quitada de la orden), lo pedido y aún no
     * recibido (En orden de compra), lo disponible sin entregar (Por entregar) y, sin nada pendiente: Entregado
     * mientras algún empleado no confirme el recibido, Recibido (o Recibido con novedad) cuando todo lo entregado
     * está confirmado, o No entregado. Antes de iniciar la gestión: Aprobado.
     *
     * Cálculos sobre las líneas gestionadas:
     * - por conseguir = Σ toProcureQuantity(); en orden = Σ mín(por conseguir de la línea, pedido no recibido de la línea);
     *   por pedir (sin orden) = por conseguir − en orden.
     * - por entregar = Σ deliverableQuantity() (inventario + comprado recibido − entregado).
     * - sin confirmar = entregado − entregado con recibido confirmado.
     *
     * @param  Collection<int, RequisitionItem>  $group
     * @param  array<int, int>  $open  lo pedido y no recibido en órdenes vigentes, por línea de requisición
     * @param  list<string>  $numbers  números de las órdenes vigentes que lo cubren
     * @param  array<int, array{confirmed: int, issue: bool}>  $receipts  recibido confirmado por línea de requisición (vacío = nada confirmado)
     * @return array{status: string, status_class: string, status_detail: string|null}
     */
    private function status(Collection $group, array $open, array $numbers, array $receipts = []): array
    {
        $managed = $group->filter(fn (RequisitionItem $item) => (bool) $item->requisition?->status->isManaged());

        if ($managed->isEmpty()) {
            return ['status' => 'Aprobado', 'status_class' => 'bg-secondary', 'status_detail' => 'Gestión sin iniciar'];
        }

        $toProcure = (int) $managed->sum(fn (RequisitionItem $item) => $item->toProcureQuantity());
        $ordered = (int) $managed->sum(fn (RequisitionItem $item) => min($item->toProcureQuantity(), $open[$item->id] ?? 0));
        $toOrder = $toProcure - $ordered;
        $deliverable = (int) $managed->sum(fn (RequisitionItem $item) => $item->deliverableQuantity());
        $delivered = (int) $managed->sum('delivered_quantity');
        $notDelivered = (int) $managed->sum('not_delivered_quantity');
        $unconfirmed = $delivered - (int) $managed->sum(fn (RequisitionItem $item) => $receipts[$item->id]['confirmed'] ?? 0);
        $withIssue = $managed->contains(fn (RequisitionItem $item) => $receipts[$item->id]['issue'] ?? false);
        $notDeliveredDetail = $notDelivered > 0 ? "{$notDelivered} no entregado(s)" : null;

        return match (true) {
            $toOrder > 0 => ['status' => 'Por comprar', 'status_class' => 'bg-warning text-dark', 'status_detail' => "{$toOrder} sin orden de compra"],
            $ordered > 0 => ['status' => 'En orden de compra', 'status_class' => 'bg-info text-dark',
                'status_detail' => ($numbers !== [] ? 'OC '.implode(', ', $numbers).' · ' : '')."{$ordered} por recibir"],
            $deliverable > 0 => ['status' => 'Por entregar', 'status_class' => 'bg-primary', 'status_detail' => "{$deliverable} disponible(s)"],
            $delivered > 0 && $unconfirmed > 0 => ['status' => 'Entregado', 'status_class' => 'bg-dark',
                'status_detail' => implode(' · ', array_filter(["{$unconfirmed} sin confirmar recibido", $notDeliveredDetail]))],
            $delivered > 0 && $withIssue => ['status' => 'Recibido con novedad', 'status_class' => 'bg-danger', 'status_detail' => $notDeliveredDetail],
            $delivered > 0 => ['status' => 'Recibido', 'status_class' => 'bg-success', 'status_detail' => $notDeliveredDetail],
            default => ['status' => 'No entregado', 'status_class' => 'bg-danger', 'status_detail' => null],
        };
    }

    /**
     * Cantidad entregada con el recibido confirmado por el empleado (o por Administrativa en su nombre) y si alguna
     * de esas entregas tuvo novedad, por línea de requisición.
     *
     * @param  Collection<int, int>  $requisitionItemIds
     * @return array<int, array{confirmed: int, issue: bool}>
     */
    private function receipts(Collection $requisitionItemIds): array
    {
        $receipts = [];

        $lines = DeliveryItem::query()->whereIn('requisition_item_id', $requisitionItemIds->all())
            ->whereHas('delivery', fn ($query) => $query->whereNotNull('received_at'))
            ->with('delivery:id,received_at,receipt_issue')->get();

        foreach ($lines as $line) {
            $current = $receipts[$line->requisition_item_id] ?? ['confirmed' => 0, 'issue' => false];
            $receipts[$line->requisition_item_id] = [
                'confirmed' => $current['confirmed'] + (int) $line->quantity,
                'issue' => $current['issue'] || filled($line->delivery?->receipt_issue),
            ];
        }

        return $receipts;
    }

    /**
     * Números de las órdenes vigentes con algo por recibir, por artículo.
     *
     * Toma las fuentes con recibido menor que lo pedido, descarta las de órdenes anuladas y las líneas libres sin
     * artículo, y devuelve cada número una sola vez por artículo (indexa por id de orden antes de listar).
     *
     * @param  Collection<int, int>  $requisitionItemIds
     * @return array<int, list<string>>
     */
    private function openOrderNumbers(Collection $requisitionItemIds): array
    {
        $numbers = [];

        $sources = PurchaseOrderSource::query()->whereIn('requisition_item_id', $requisitionItemIds->all())
            ->whereColumn('received_quantity', '<', 'quantity')
            ->with(['purchaseOrderItem:id,purchase_order_id,article_id', 'purchaseOrderItem.purchaseOrder:id,number,status'])->get();

        foreach ($sources as $source) {
            $line = $source->purchaseOrderItem;
            $order = $line?->purchaseOrder;

            if ($line !== null && $order !== null && $order->status !== PurchaseOrderStatus::Voided && $line->article_id !== null) {
                $numbers[$line->article_id][$order->id] = $order->displayNumber();
            }
        }

        return array_map(fn (array $list) => array_values($list), $numbers);
    }

    /**
     * Valor a comprar en pesos enteros (sin decimales), decisiones del 2026-11-20:
     * - Subtotal = cantidad × precio unitario, redondeado al peso.
     * - IVA POR UNIDAD = precio unitario × tarifa, redondeado SIEMPRE al peso siguiente; el IVA de la línea es ese
     *   valor × la cantidad (como en la factura: varias unidades pueden sumar varios pesos más que el IVA del subtotal).
     * Se calcula en centavos y centésimas de punto con enteros para no arrastrar errores de coma flotante
     * (ej. 100 × 19 % = 19, no 20).
     *
     * Ejemplo: 3 unidades a $1.050,50 con IVA 19 %: subtotal = 3.151,5 → $3.152; IVA por unidad = 199,5945 → $200;
     * IVA = 200 × 3 = $600; total = $3.752. La tarifa llega como porcentaje (19 = 19 %), no como fracción.
     *
     * @return array{subtotal: int, unit_vat: int, vat: int, total: int}
     */
    public static function purchaseAmounts(int $quantity, string $unitPrice, string $vatRate): array
    {
        $priceCents = (int) round((float) $unitPrice * 100);
        $rateHundredths = (int) round((float) $vatRate * 100);

        $subtotal = intdiv($quantity * $priceCents + 50, 100);
        // centavos × centésimas de punto = millonésimas de peso: se sube al peso siguiente.
        $unitVat = intdiv($priceCents * $rateHundredths + 999_999, 1_000_000);
        $vat = $unitVat * $quantity;

        return ['subtotal' => $subtotal, 'unit_vat' => $unitVat, 'vat' => $vat, 'total' => $subtotal + $vat];
    }
}
