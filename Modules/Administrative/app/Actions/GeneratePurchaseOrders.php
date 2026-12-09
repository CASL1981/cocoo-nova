<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Models\Provider;
use App\Settings\CompanySettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Enums\PurchaseOrderGroup;
use Modules\Administrative\App\Enums\PurchaseOrderLogAction;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\PriceListItem;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Support\PurchaseOrderRules;

/**
 * Genera las órdenes de compra de un período y una categoría con gestión iniciada (paso 10).
 *
 * Reglas (decisiones del 2026-11-20):
 * - Toma lo que falta por conseguir de cada línea de requisición (Por comprar) menos lo ya pedido en órdenes
 *   vigentes; así se puede volver a generar (extraordinarias, faltantes cerrados) sin duplicar.
 * - Una orden por proveedor del artículo y grupo de C.U.: Oficina Principal y Farmacias (las sedes "Otro" van con
 *   las farmacias). Una línea por C.U. y artículo, que guarda qué líneas de requisición cubre.
 * - Precio de la lista vigente (queda también como precio de lista); sin lista vigente la línea queda en 0 y la
 *   orden no se puede aprobar hasta ponerle precio. Valores en pesos enteros, IVA por unidad hacia arriba.
 * - Los artículos sin proveedor preferido no se pueden pedir: se informan.
 */
final class GeneratePurchaseOrders
{
    public function __construct(
        private readonly RequisitionManagement $management,
        private readonly PurchaseOrderRules $rules,
        private readonly AssignPurchaseOrderNumber $numbers,
        private readonly ManagePurchaseOrderLines $lines,
        private readonly CompanySettings $company,
    ) {}

    /**
     * Genera las órdenes. `$articleIds` = artículos que se piden (los desmarcados quedan en Por comprar, por ejemplo
     * para caja menor, decisión del 2026-11-24); null = todos.
     *
     * Agrupación: una orden por (proveedor preferido del artículo, grupo de C.U.); dentro de ella una línea por
     * (C.U., artículo) con cantidad = Σ lo que falta pedir de las líneas de requisición que cubre.
     * Ej. 3 farmacias piden resmas al mismo proveedor y Oficina Principal también → 2 órdenes (Farmacias con 3
     * líneas y Oficina Principal con 1).
     *
     * @param  list<int|string>|null  $articleIds
     * @return array{orders: list<PurchaseOrder>, skipped: list<string>} órdenes creadas (en Borrador) y nombres de
     *                                                                   artículos sin proveedor preferido
     *
     * @throws ValidationException si la gestión no se ha iniciado, se envió una lista vacía de artículos o no queda
     *                             nada que pedir con proveedor preferido
     */
    public function execute(Period $period, string $category, ?array $articleIds = null): array
    {
        if (! $this->management->started($period->id, $category)) {
            throw ValidationException::withMessages(['purchase_orders' => "Primero inicia la gestión de {$category} en {$period->name}."]);
        }

        if ($articleIds === []) {
            throw ValidationException::withMessages(['purchase_orders' => 'Marca al menos un artículo para pedir.']);
        }

        $pending = $this->pending($period, $category);

        if ($articleIds !== null) {
            $ids = array_map('intval', $articleIds);
            $pending = $pending->filter(fn (array $row) => in_array($row['item']->article_id, $ids, true))->values();
        }

        // Los artículos sin proveedor preferido no se pueden pedir: se separan para informarlos (una vez por nombre).
        $skipped = $pending->filter(fn (array $row) => $row['item']->article?->preferred_provider_id === null)
            ->map(fn (array $row) => (string) $row['item']->article?->name)->unique()->values()->all();
        $pending = $pending->reject(fn (array $row) => $row['item']->article?->preferred_provider_id === null);

        if ($pending->isEmpty()) {
            throw ValidationException::withMessages(['purchase_orders' => $skipped === []
                ? "No hay nada por comprar de {$category} en {$period->name} que no esté ya en una orden vigente."
                : 'Los artículos por comprar no tienen proveedor preferido: '.implode(', ', $skipped).'.']);
        }

        // Precio vigente hoy por artículo: el de la lista activa de su proveedor preferido que cubre la fecha.
        $prices = PriceListItem::currentFor($pending->map(fn (array $row) => $row['item']->article)->unique('id')->values(), CarbonImmutable::today());

        $orders = DB::transaction(function () use ($pending, $prices, $period, $category): array {
            $orders = [];
            // Clave "id del proveedor|grupo" (ej. "12|pharmacies"): las sedes Oficina Principal van aparte; farmacias,
            // sedes "Otro" y sin sede van al grupo Farmacias.
            $groups = $pending->groupBy(fn (array $row) => $row['item']->article?->preferred_provider_id.'|'
                .PurchaseOrderGroup::forServicePointType($row['item']->requisition?->servicePoint?->type)->value);

            foreach ($groups as $key => $rows) {
                [$providerId, $group] = explode('|', (string) $key);
                $orders[] = $this->createOrder(Provider::query()->withTrashed()->findOrFail((int) $providerId), PurchaseOrderGroup::from($group), $rows, $prices, $period, $category);
            }

            return $orders;
        });

        return ['orders' => $orders, 'skipped' => array_values($skipped)];
    }

    /**
     * Indica si queda algo que se pueda llevar a una orden nueva: cantidad por conseguir que no está en una orden
     * vigente, de un artículo con proveedor preferido. El consolidado oculta "Generar órdenes de compra" si no.
     */
    public function hasOrderable(Period $period, string $category): bool
    {
        return $this->pending($period, $category)
            ->contains(fn (array $row) => $row['item']->article?->preferred_provider_id !== null);
    }

    /**
     * Vista previa del modal "Generar órdenes de compra": por artículo con proveedor, la cantidad que se pediría
     * (Σ de lo que falta pedir en todas las requisiciones y C.U.). Ordenado por proveedor y nombre.
     *
     * @return list<array{article_id: int, code: string, name: string, unit: string, provider: string, quantity: int}>
     */
    public function orderable(Period $period, string $category): array
    {
        $pending = $this->pending($period, $category)->filter(fn (array $row) => $row['item']->article?->preferred_provider_id !== null);
        $providers = Provider::query()->withTrashed()
            ->whereKey($pending->map(fn (array $row) => $row['item']->article?->preferred_provider_id)->unique()->all())->pluck('name', 'id');

        return array_values($pending->groupBy(fn (array $row) => $row['item']->article_id)
            ->map(function (Collection $rows) use ($providers): array {
                $article = $rows->first()['item']->article;

                return [
                    'article_id' => (int) $article?->id,
                    'code' => (string) $article?->code,
                    'name' => (string) $article?->name,
                    'unit' => (string) $article?->unit,
                    'provider' => (string) $providers->get((int) $article?->preferred_provider_id, ''),
                    'quantity' => (int) $rows->sum('quantity'),
                ];
            })
            ->sortBy(fn (array $row) => [$row['provider'], $row['name']])->all());
    }

    /**
     * Lo que falta por conseguir de cada línea de requisición en gestión, menos lo ya pedido en órdenes vigentes.
     * Delega en PurchaseOrderRules::unordered(), el único lugar donde se calcula (cantidad = máx(0, por conseguir −
     * pedido y aún no recibido)).
     *
     * @return Collection<int, array{item: RequisitionItem, quantity: positive-int}>
     */
    private function pending(Period $period, string $category): Collection
    {
        return $this->rules->unordered($period, $category);
    }

    /**
     * Crea una orden en Borrador para un proveedor y grupo de C.U., con sus líneas, las fuentes (qué línea de
     * requisición cubre cada una y cuánto), los totales y el historial. Copia del proveedor nombre y NIT (snapshot) y
     * de su vinculación administrativa la condición y el plazo de pago; sitio y tiempo de entrega por defecto salen
     * de Datos de la empresa. Si el número se asigna al crear (parámetro), lo asigna aquí.
     *
     * @param  Collection<int, array{item: RequisitionItem, quantity: positive-int}>  $rows
     * @param  Collection<int, PriceListItem>  $prices
     */
    private function createOrder(Provider $provider, PurchaseOrderGroup $group, Collection $rows, Collection $prices, Period $period, string $category): PurchaseOrder
    {
        $linkage = $this->rules->linkage($provider->id);

        $order = PurchaseOrder::query()->create([
            'provider_id' => $provider->id,
            'provider_name' => $provider->name,
            'provider_nit' => $provider->identification,
            'period_id' => $period->id,
            'category' => $category,
            'recipient_group' => $group,
            'order_date' => CarbonImmutable::today()->toDateString(),
            'payment_condition' => $linkage?->payment_condition,
            'payment_term' => $linkage?->payment_term,
            'delivery_place' => $this->company->purchaseDeliveryPlace(),
            'delivery_time' => $this->company->purchase_delivery_time,
        ]);

        // Una línea por C.U. y artículo, con las líneas de requisición que cubre. Clave "id de sede|id de artículo"
        // (0 = requisición sin sede).
        $byLine = $rows->groupBy(fn (array $row) => ($row['item']->requisition->service_point_id ?? 0).'|'.$row['item']->article_id);

        foreach ($byLine as $lineRows) {
            $first = $lineRows->first()['item'];
            $article = $first->article;
            $price = $prices->get($first->article_id);

            // Con precio vigente: precio de lista = precio de la orden (antes de IVA) y su tarifa. Sin precio: lista
            // null, precio 0 e IVA 0; la orden no se aprueba hasta corregir el precio.
            $line = $order->items()->make([
                'service_point_id' => $first->requisition?->service_point_id,
                'article_id' => $first->article_id,
                'description' => $article !== null ? $article->name : 'Artículo',
                'unit' => $article?->unit,
                'brand' => $article?->brand,
                'quantity' => (int) $lineRows->sum('quantity'),
                'list_price' => $price?->unit_price,
                'unit_price' => $price !== null ? $price->unit_price : 0,
                'vat_rate' => $price !== null ? $price->vat_rate : 0,
            ]);
            // Subtotal, IVA por unidad (al peso siguiente), IVA y total en pesos enteros (RequisitionConsolidation::purchaseAmounts).
            $line->recalculate()->save();

            foreach ($lineRows as $row) {
                $line->sources()->create(['requisition_item_id' => $row['item']->id, 'quantity' => $row['quantity']]);
            }
        }

        $this->lines->syncTotals($order);
        $order->logs()->create(['action' => PurchaseOrderLogAction::Created, 'comment' => "Generada desde el consolidado de {$category} · {$period->name}."]);

        if ($this->numbers->assignsOn('create')) {
            $this->numbers->execute($order);
        }

        return $order;
    }
}
