<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Enums\KardexMovementType;
use Modules\Administrative\App\Enums\PurchaseOrderLogAction;
use Modules\Administrative\App\Enums\PurchaseOrderStatus;
use Modules\Administrative\App\Enums\RequisitionLogAction;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Models\PurchaseOrderItem;
use Modules\Administrative\App\Models\PurchaseReceipt;
use Modules\Administrative\App\Models\PurchaseReceiptItem;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Support\PurchaseOrderNotices;
use Modules\Administrative\App\Support\PurchaseOrderRules;

/**
 * Recepción de lo comprado (paso 10, decisiones del 2026-11-20). El proveedor entrega en Administrativa, que luego
 * despacha a cada C.U. con la entrega del paso 9.
 *
 * - Se reciben TODAS las líneas (también las de artículos sin kardex): las de artículos de kardex generan su
 *   Entrada; las demás solo quedan recibidas. Se admiten recepciones parciales en varias entregas.
 * - Lo recibido de una línea de la orden se reparte entre las líneas de requisición que cubre, en orden de id de la
 *   línea de requisición (en la práctica, el orden de número de requisición), y suma a
 *   `purchase_received_quantity`: queda listo para entregar.
 * - Compra por caja menor (sin orden, normalmente faltantes de poco valor): registra fecha, soporte, valor pagado y
 *   observación sobre lo que una requisición tiene por conseguir y no está pedido en una orden vigente. Se registra
 *   por requisición (panel de entrega) o desde el consolidado para varios artículos con un solo soporte, repartido
 *   entre las requisiciones en orden de número (pettyCashForPeriod).
 */
final class ReceivePurchases
{
    public function __construct(
        private readonly RegisterKardexMovement $kardex,
        private readonly PurchaseOrderRules $rules,
        private readonly PurchaseOrderNotices $notices,
    ) {}

    /**
     * Registra lo que llegó de una orden. `$quantities` = id de línea de la orden => cantidad recibida.
     *
     * Cada cantidad va de 0 a lo pendiente de la línea (pedido − recibido − faltante liberado); las líneas en 0 se
     * omiten. Estado resultante: Recibida parcial si queda algo pendiente; si no, Cerrada con faltantes cuando alguna
     * línea tuvo faltante liberado, o Recibida.
     *
     * @param  array<int|string, int|string|null>  $quantities
     * @param  CarbonImmutable|string  $receivedOn  fecha de recepción (no futura); también fecha de la Entrada de kardex
     * @param  ?string  $documentNumber  número de la factura o remisión (opcional)
     * @return PurchaseReceipt la recepción creada
     *
     * @throws ValidationException si la orden no espera mercancía, la fecha es futura, una línea no es de la orden o
     *                             su cantidad está fuera de rango, o no se recibió nada
     */
    public function receiveOrder(PurchaseOrder $order, array $quantities, CarbonImmutable|string $receivedOn, ?string $documentNumber = null, ?string $observations = null): PurchaseReceipt
    {
        if (! $order->status->awaitsGoods()) {
            throw ValidationException::withMessages(['purchase_order' => 'Solo se recibe mercancía de una orden aprobada que la espera.']);
        }

        $date = $this->date($receivedOn);
        $items = $order->items()->with('article')->get()->keyBy('id');
        $plan = [];

        foreach ($quantities as $itemId => $quantity) {
            $item = $items->get((int) $itemId) ?? throw ValidationException::withMessages(['lines' => 'Una de las líneas no pertenece a la orden.']);
            $quantity = (int) $quantity;

            if ($quantity < 0 || $quantity > $item->pendingQuantity()) {
                throw ValidationException::withMessages(["lines.{$item->id}" => "Entre 0 y {$item->pendingQuantity()} (lo que falta por recibir)."]);
            }

            if ($quantity > 0) {
                $plan[$item->id] = $quantity;
            }
        }

        if ($plan === []) {
            throw ValidationException::withMessages(['lines' => 'Indica la cantidad recibida de al menos una línea.']);
        }

        $receipt = DB::transaction(function () use ($order, $items, $plan, $date, $documentNumber, $observations): PurchaseReceipt {
            $receipt = $order->receipts()->create([
                'received_on' => $date->toDateString(),
                'document_number' => $this->text($documentNumber),
                'observations' => $this->text($observations),
            ]);
            $reference = 'Recepción de la orden de compra '.$order->displayNumber();

            foreach ($plan as $itemId => $quantity) {
                $item = $items->get($itemId);

                if ($item === null) {
                    continue;
                }

                $receiptItem = $receipt->items()->create(['purchase_order_item_id' => $item->id, 'article_id' => $item->article_id, 'quantity' => $quantity]);
                $this->enterStock($item->article, $quantity, $date, $reference, $receiptItem);
                $item->increment('received_quantity', $quantity);
                $this->allocate($item, $quantity);
            }

            // Sin pendientes: Recibida, o Cerrada con faltantes si alguna línea tuvo su faltante liberado.
            $lines = $order->items()->get();
            $order->update(['status' => match (true) {
                $lines->contains(fn (PurchaseOrderItem $item) => $item->pendingQuantity() > 0) => PurchaseOrderStatus::PartiallyReceived,
                $lines->contains(fn (PurchaseOrderItem $item) => $item->released_quantity > 0) => PurchaseOrderStatus::ClosedWithShortages,
                default => PurchaseOrderStatus::Received,
            }]);
            // Comentario del historial: "Factura N. observación" (null si no hay ninguno de los dos).
            $order->logs()->create(['action' => PurchaseOrderLogAction::Received, 'comment' => collect([
                filled($documentNumber) ? "Factura {$documentNumber}" : null, $this->text($observations),
            ])->filter()->implode('. ') ?: null]);

            return $receipt;
        });

        $this->notices->received($order);

        return $receipt;
    }

    /**
     * Compra por caja menor de lo que una requisición tiene por conseguir. `$quantities` = id de línea de la
     * requisición => cantidad comprada.
     *
     * Máximo por línea = lo que tiene por conseguir − lo pedido y aún no recibido en órdenes vigentes
     * (pettyCashAvailable). Ej. faltan 6 y hay 4 en una orden enviada → se pueden comprar 2 por caja menor.
     *
     * @param  array<int|string, int|string|null>  $quantities
     * @param  ?string  $documentNumber  número de la factura o recibo (obligatorio)
     * @param  int|string|null  $amountPaid  valor total pagado en pesos enteros (obligatorio, ≥ 1)
     * @return PurchaseReceipt la recepción de caja menor
     *
     * @throws ValidationException si la fecha es futura, una línea no es de la requisición o su cantidad está fuera de
     *                             rango, no se compró nada, o faltan soporte o valor (ver storePettyCash())
     */
    public function pettyCash(Requisition $requisition, array $quantities, CarbonImmutable|string $receivedOn, ?string $documentNumber, int|string|null $amountPaid, ?string $observations = null): PurchaseReceipt
    {
        $date = $this->date($receivedOn);
        $items = $requisition->items()->with('article')->get()->keyBy('id');
        $available = $this->pettyCashAvailable($items);
        $plan = [];

        foreach ($quantities as $itemId => $quantity) {
            $item = $items->get((int) $itemId) ?? throw ValidationException::withMessages(['lines' => 'Una de las líneas no pertenece a la requisición.']);
            $quantity = (int) $quantity;
            $max = $available[$item->id] ?? 0;

            if ($quantity < 0 || $quantity > $max) {
                throw ValidationException::withMessages(["lines.{$item->id}" => "Entre 0 y {$max} (por comprar y no pedido en una orden vigente)."]);
            }

            if ($quantity > 0) {
                $plan[$item->id] = $quantity;
            }
        }

        if ($plan === []) {
            throw ValidationException::withMessages(['lines' => 'Indica la cantidad comprada de al menos un artículo.']);
        }

        return $this->storePettyCash(collect($plan)->map(fn (int $quantity, int $itemId) => ['item' => $items->get($itemId), 'quantity' => $quantity])->values(),
            $date, $documentNumber, $amountPaid, $observations, $requisition);
    }

    /**
     * Por artículo de un período y una categoría en gestión: lo que se puede comprar por caja menor (por conseguir y
     * sin orden de compra vigente). Alimenta el modal "Compra por caja menor" del consolidado.
     *
     * `available` = Σ de lo que falta pedir del artículo en todas las requisiciones (PurchaseOrderRules::unordered).
     *
     * @return list<array{article_id: int, code: string, name: string, unit: string, is_stocked: bool, available: int}>
     */
    public function pettyCashArticles(Period $period, string $category): array
    {
        return array_values($this->rules->unordered($period, $category)->groupBy(fn (array $row) => $row['item']->article_id)
            ->map(function (Collection $rows): array {
                $article = $rows->first()['item']->article;

                return [
                    'article_id' => (int) $article?->id,
                    'code' => (string) $article?->code,
                    'name' => (string) $article?->name,
                    'unit' => (string) $article?->unit,
                    'is_stocked' => (bool) $article?->is_stocked,
                    'available' => (int) $rows->sum('quantity'),
                ];
            })
            ->sortBy('name')->all());
    }

    /**
     * Compra por caja menor desde el consolidado (decisión del 2026-11-24): un solo soporte y valor pagado para
     * varios artículos. `$quantities` = id de artículo => cantidad comprada; cada cantidad se reparte entre las
     * requisiciones del período y la categoría en orden de número, sin superar lo que cada una tiene por conseguir
     * fuera de órdenes vigentes.
     *
     * Reparto: se recorren las líneas pendientes del artículo en el orden que entrega PurchaseOrderRules::unordered()
     * (número de requisición) y cada una toma mín(lo que queda por repartir, lo que le falta). Ej. se compran 5 y
     * REQ-1 necesita 3 y REQ-2 necesita 4 → REQ-1 recibe 3 y REQ-2 recibe 2.
     *
     * @param  array<int|string, int|string|null>  $quantities
     * @param  ?string  $documentNumber  número de la factura o recibo (obligatorio)
     * @param  int|string|null  $amountPaid  valor total de la compra en pesos enteros (obligatorio, ≥ 1)
     * @return PurchaseReceipt la recepción de caja menor
     *
     * @throws ValidationException si la fecha es futura, una cantidad está fuera de rango, no se compró nada, o faltan
     *                             soporte o valor
     */
    public function pettyCashForPeriod(Period $period, string $category, array $quantities, CarbonImmutable|string $receivedOn, ?string $documentNumber, int|string|null $amountPaid, ?string $observations = null): PurchaseReceipt
    {
        $date = $this->date($receivedOn);
        $byArticle = $this->rules->unordered($period, $category)->groupBy(fn (array $row) => $row['item']->article_id);
        $plan = collect();

        foreach ($quantities as $articleId => $quantity) {
            $quantity = (int) $quantity;
            $rows = $byArticle->get((int) $articleId, collect());
            $max = (int) $rows->sum('quantity');

            if ($quantity < 0 || $quantity > $max) {
                throw ValidationException::withMessages(["lines.{$articleId}" => "Entre 0 y {$max} (por comprar y no pedido en una orden vigente)."]);
            }

            foreach ($rows as $row) {
                if ($quantity === 0) {
                    break;
                }

                $take = min($quantity, $row['quantity']);
                $plan->push(['item' => $row['item'], 'quantity' => $take]);
                $quantity -= $take;
            }
        }

        if ($plan->isEmpty()) {
            throw ValidationException::withMessages(['lines' => 'Indica la cantidad comprada de al menos un artículo.']);
        }

        return $this->storePettyCash($plan, $date, $documentNumber, $amountPaid, $observations);
    }

    /**
     * Registra la recepción de caja menor: soporte y valor obligatorios, Entrada de kardex por línea, lo comprado
     * queda listo para entregar y cada requisición tocada lo anota en su historial.
     *
     * El valor pagado no se reparte entre líneas: se guarda una sola vez en la recepción.
     *
     * @param  iterable<int, array{item: RequisitionItem|null, quantity: int}>  $plan
     * @param  ?Requisition  $requisition  requisición de origen (panel de entrega); null = compra desde el consolidado
     *
     * @throws ValidationException si falta el número del soporte o el valor pagado no es un número ≥ 1
     */
    private function storePettyCash(iterable $plan, CarbonImmutable $date, ?string $documentNumber, int|string|null $amountPaid, ?string $observations, ?Requisition $requisition = null): PurchaseReceipt
    {
        if (blank($documentNumber)) {
            throw ValidationException::withMessages(['document_number' => 'Escribe el número de la factura o del recibo.']);
        }

        if (! is_numeric($amountPaid) || (int) $amountPaid < 1) {
            throw ValidationException::withMessages(['amount_paid' => 'Escribe el valor pagado (pesos, sin decimales).']);
        }

        return DB::transaction(function () use ($plan, $date, $documentNumber, $amountPaid, $observations, $requisition): PurchaseReceipt {
            $receipt = PurchaseReceipt::query()->create([
                'petty_cash' => true,
                'received_on' => $date->toDateString(),
                'document_number' => $this->text($documentNumber),
                'amount_paid' => (int) $amountPaid,
                'observations' => $this->text($observations),
            ]);
            $reference = $requisition !== null ? "Caja menor · requisición {$requisition->number()}" : "Caja menor · soporte {$this->text($documentNumber)}";
            $requisitionIds = [];

            foreach ($plan as ['item' => $item, 'quantity' => $quantity]) {
                if ($item === null || $quantity < 1) {
                    continue;
                }

                $receiptItem = $receipt->items()->create(['requisition_item_id' => $item->id, 'article_id' => $item->article_id, 'quantity' => $quantity]);
                $this->enterStock($item->article, $quantity, $date, $reference, $receiptItem);
                $item->purchase_received_quantity += $quantity;
                $item->syncDeliveryStatus()->save();
                $requisitionIds[$item->requisition_id] = true;
            }

            // Valor con separador de miles colombiano (ej. 125000 → "$125.000").
            $comment = collect(["Soporte {$documentNumber}", 'valor $'.number_format((int) $amountPaid, 0, ',', '.'), $this->text($observations)])->filter()->implode('. ');
            $requisitions = $requisition !== null ? collect([$requisition]) : Requisition::query()->whereKey(array_keys($requisitionIds))->get();

            foreach ($requisitions as $touched) {
                // Desde el consolidado el valor es de toda la compra (varias requisiciones).
                $touched->logs()->create(['action' => RequisitionLogAction::PettyCashPurchase,
                    'comment' => $requisition !== null ? $comment : "Compra del consolidado. {$comment} (valor total de la compra)."]);
            }

            return $receipt;
        });
    }

    /**
     * Por línea de requisición: lo que se puede comprar por caja menor (por conseguir − pedido en órdenes vigentes).
     *
     * Disponible = máx(0, RequisitionItem::toProcureQuantity() − pedido y no recibido en órdenes vigentes
     * (PurchaseOrderRules::openOrdered)).
     *
     * @param  Collection<int, RequisitionItem>  $items
     * @return array<int, int> id de la línea => unidades que se pueden comprar
     */
    public function pettyCashAvailable(Collection $items): array
    {
        $open = $this->rules->openOrdered($items->pluck('id'));

        return $items->mapWithKeys(fn (RequisitionItem $item) => [$item->id => max(0, $item->toProcureQuantity() - ($open[$item->id] ?? 0))])->all();
    }

    /**
     * Reparte lo recibido entre las líneas de requisición que cubre la línea de la orden, en orden de id de la línea
     * de requisición.
     *
     * Cada fuente toma mín(lo que queda por repartir, lo que cubre − lo que ya recibió). Ej. llegan 7 y la línea cubre
     * REQ-1 con 4 y REQ-2 con 5 → REQ-1 recibe 4 y REQ-2 recibe 3. Si llega más de lo que cubren las fuentes (línea
     * agregada a mano sin requisiciones), el sobrante no se asigna a ninguna requisición.
     */
    private function allocate(PurchaseOrderItem $item, int $quantity): void
    {
        foreach ($item->sources()->with('requisitionItem')->orderBy('requisition_item_id')->get() as $source) {
            $take = min($quantity, max(0, $source->quantity - $source->received_quantity));

            if ($take === 0 || $source->requisitionItem === null) {
                continue;
            }

            $source->increment('received_quantity', $take);
            $requisitionItem = $source->requisitionItem;
            $requisitionItem->purchase_received_quantity += $take;
            $requisitionItem->syncDeliveryStatus()->save();
            $quantity -= $take;

            if ($quantity === 0) {
                break;
            }
        }
    }

    /**
     * Registra la Entrada de kardex de lo recibido, solo para artículos de inventario propio, y enlaza el movimiento
     * con la línea de la recepción. Se usa el artículo recargado (fresh) para partir del saldo actual.
     */
    private function enterStock(?Article $article, int $quantity, CarbonImmutable $date, string $reference, PurchaseReceiptItem $source): void
    {
        if ($article === null || ! $article->is_stocked) {
            return;
        }

        $movement = $this->kardex->execute($article->fresh() ?? $article, KardexMovementType::Entry, $quantity, $date, $reference, null, $source);
        $source->update(['kardex_movement_id' => $movement->id]);
    }

    /**
     * Fecha de recepción al inicio del día.
     *
     * @throws ValidationException si es futura
     */
    private function date(CarbonImmutable|string $date): CarbonImmutable
    {
        $parsed = CarbonImmutable::parse($date)->startOfDay();

        if ($parsed->greaterThan(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['received_on' => 'La fecha de recepción no puede ser futura.']);
        }

        return $parsed;
    }

    /** Texto opcional sin espacios en los extremos; vacío = null. */
    private function text(?string $text): ?string
    {
        return filled($text) ? trim((string) $text) : null;
    }
}
