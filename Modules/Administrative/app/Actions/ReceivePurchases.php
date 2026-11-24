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
 * - Se reciben TODAS las líneas: las de artículos de kardex generan su Entrada; las demás solo quedan recibidas.
 * - Lo recibido de una línea de la orden se reparte entre las líneas de requisición que cubre, en orden de número, y
 *   suma a `purchase_received_quantity`: queda listo para entregar.
 * - Compra por caja menor (sin orden, normalmente faltantes de poco valor): registra fecha, soporte, valor pagado y
 *   observación sobre lo que una requisición tiene por conseguir y no está pedido en una orden vigente.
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
     * @param  array<int|string, int|string|null>  $quantities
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

            $pending = $order->items()->get()->contains(fn (PurchaseOrderItem $item) => $item->pendingQuantity() > 0);
            $order->update(['status' => $pending ? PurchaseOrderStatus::PartiallyReceived : PurchaseOrderStatus::Received]);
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
     * @param  array<int|string, int|string|null>  $quantities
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

        if (blank($documentNumber)) {
            throw ValidationException::withMessages(['document_number' => 'Escribe el número de la factura o del recibo.']);
        }

        if (! is_numeric($amountPaid) || (int) $amountPaid < 1) {
            throw ValidationException::withMessages(['amount_paid' => 'Escribe el valor pagado (pesos, sin decimales).']);
        }

        return DB::transaction(function () use ($requisition, $items, $plan, $date, $documentNumber, $amountPaid, $observations): PurchaseReceipt {
            $receipt = PurchaseReceipt::query()->create([
                'petty_cash' => true,
                'received_on' => $date->toDateString(),
                'document_number' => $this->text($documentNumber),
                'amount_paid' => (int) $amountPaid,
                'observations' => $this->text($observations),
            ]);
            $reference = "Caja menor · requisición {$requisition->number()}";

            foreach ($plan as $itemId => $quantity) {
                $item = $items->get($itemId);

                if ($item === null) {
                    continue;
                }

                $receiptItem = $receipt->items()->create(['requisition_item_id' => $item->id, 'article_id' => $item->article_id, 'quantity' => $quantity]);
                $this->enterStock($item->article, $quantity, $date, $reference, $receiptItem);
                $item->purchase_received_quantity += $quantity;
                $item->syncDeliveryStatus()->save();
            }

            $requisition->logs()->create(['action' => RequisitionLogAction::PettyCashPurchase, 'comment' => collect([
                "Soporte {$documentNumber}", 'valor $'.number_format((int) $amountPaid, 0, ',', '.'), $this->text($observations),
            ])->filter()->implode('. ')]);

            return $receipt;
        });
    }

    /**
     * Por línea de requisición: lo que se puede comprar por caja menor (por conseguir − pedido en órdenes vigentes).
     *
     * @param  Collection<int, RequisitionItem>  $items
     * @return array<int, int>
     */
    public function pettyCashAvailable(Collection $items): array
    {
        $open = $this->rules->openOrdered($items->pluck('id'));

        return $items->mapWithKeys(fn (RequisitionItem $item) => [$item->id => max(0, $item->toProcureQuantity() - ($open[$item->id] ?? 0))])->all();
    }

    /** Reparte lo recibido entre las líneas de requisición que cubre la línea de la orden, en orden de número. */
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

    private function enterStock(?Article $article, int $quantity, CarbonImmutable $date, string $reference, PurchaseReceiptItem $source): void
    {
        if ($article === null || ! $article->is_stocked) {
            return;
        }

        $movement = $this->kardex->execute($article->fresh() ?? $article, KardexMovementType::Entry, $quantity, $date, $reference, null, $source);
        $source->update(['kardex_movement_id' => $movement->id]);
    }

    private function date(CarbonImmutable|string $date): CarbonImmutable
    {
        $parsed = CarbonImmutable::parse($date)->startOfDay();

        if ($parsed->greaterThan(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['received_on' => 'La fecha de recepción no puede ser futura.']);
        }

        return $parsed;
    }

    private function text(?string $text): ?string
    {
        return filled($text) ? trim((string) $text) : null;
    }
}
