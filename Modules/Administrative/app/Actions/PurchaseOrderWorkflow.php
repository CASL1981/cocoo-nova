<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Enums\ProviderPurchaseStatus;
use App\Support\ProviderPurchaseCheck;
use App\Support\ProviderPurchaseRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Enums\PurchaseOrderLogAction;
use Modules\Administrative\App\Enums\PurchaseOrderStatus;
use Modules\Administrative\App\Mail\PurchaseOrderMail;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Models\PurchaseOrderSource;
use Modules\Administrative\App\Support\PurchaseOrderNotices;
use Modules\Administrative\App\Support\PurchaseOrderRules;

/**
 * Punto único del ciclo de una orden de compra (paso 10, decisiones del 2026-11-20):
 * Borrador → Revisada → Aprobada → Enviada → (recepciones en ReceivePurchases) · Cerrada con faltantes · Anulada.
 *
 * - Revisar exige líneas; aprobar exige además que todas tengan precio y aplica el tope del FO-300-01
 *   (ProviderPurchaseRules): bloquea con el formato vencido o la vinculación inactiva, y sobre el tope sin formato
 *   permite con alerta y marca la vinculación. Aprueba el director del proceso Administrativo (lo valida la Policy).
 * - El número se asigna al aprobar si así está configurado.
 * - Devolver a borrador y anular piden comentario o motivo. Anular solo sin recepciones; cerrar con faltantes deja
 *   lo pedido en lo recibido y el resto vuelve a "Por comprar" (suele comprarse por caja menor).
 * - Enviar: botón manual al correo del contacto comercial (editable), con el PDF adjunto; se puede reenviar.
 */
final class PurchaseOrderWorkflow
{
    public function __construct(
        private readonly PurchaseOrderRules $rules,
        private readonly ProviderPurchaseRules $providerRules,
        private readonly AssignPurchaseOrderNumber $numbers,
        private readonly PurchaseOrderNotices $notices,
    ) {}

    public function review(PurchaseOrder $order): PurchaseOrder
    {
        $this->ensureStatus($order, [PurchaseOrderStatus::Draft], 'Solo se revisa una orden en borrador.');

        if ($order->items()->doesntExist()) {
            throw ValidationException::withMessages(['purchase_order' => 'La orden no tiene líneas.']);
        }

        $this->transition($order, PurchaseOrderStatus::Reviewed, PurchaseOrderLogAction::Reviewed, null, ['reviewed_by' => auth()->id(), 'reviewed_at' => now()]);
        $this->notices->reviewed($order);

        return $order;
    }

    /**
     * Aprueba la orden. Devuelve el resultado del tope del FO-300-01 para mostrar la alerta (FormRequired) o null.
     */
    public function approve(PurchaseOrder $order): ?ProviderPurchaseCheck
    {
        $this->ensureStatus($order, [PurchaseOrderStatus::Reviewed], 'Solo se aprueba una orden revisada.');

        if ($order->items()->where('unit_price', '<=', 0)->exists()) {
            throw ValidationException::withMessages(['purchase_order' => 'Hay líneas sin precio: devuelve la orden a borrador y ponles el precio.']);
        }

        $check = $this->providerCheck($order);

        if ($check->status === ProviderPurchaseStatus::Blocked) {
            throw ValidationException::withMessages(['purchase_order' => (string) $check->message]);
        }

        DB::transaction(function () use ($order, $check): void {
            $this->transition($order, PurchaseOrderStatus::Approved, PurchaseOrderLogAction::Approved,
                $check->status === ProviderPurchaseStatus::FormRequired ? $check->message : null,
                ['approved_by' => auth()->id(), 'approved_at' => now()]);

            if ($check->status === ProviderPurchaseStatus::FormRequired && ($linkage = $this->rules->linkage($order->provider_id)) !== null) {
                $this->providerRules->markFormRequired($linkage, (string) ($check->reason ?? $check->message));
            }

            if ($this->numbers->assignsOn('approve')) {
                $this->numbers->execute($order);
            }
        });

        $this->notices->approved($order);

        return $check->status === ProviderPurchaseStatus::FormRequired ? $check : null;
    }

    /** Devuelve a borrador una orden revisada o aprobada que aún no se envió, con comentario obligatorio. */
    public function returnToDraft(PurchaseOrder $order, ?string $comment): PurchaseOrder
    {
        $this->ensureStatus($order, [PurchaseOrderStatus::Reviewed, PurchaseOrderStatus::Approved], 'Solo se devuelve una orden revisada o aprobada sin enviar.');
        $comment = $this->requiredText($comment, 'comment', 'Escribe por qué la devuelves a borrador.');

        $this->transition($order, PurchaseOrderStatus::Draft, PurchaseOrderLogAction::Returned, $comment,
            ['reviewed_by' => null, 'reviewed_at' => null, 'approved_by' => null, 'approved_at' => null]);
        $this->notices->returned($order, $comment);

        return $order;
    }

    /** Anula una orden sin recepciones (motivo obligatorio): lo que cubría vuelve a Por comprar. Conserva su número. */
    public function void(PurchaseOrder $order, ?string $reason): PurchaseOrder
    {
        $this->ensureStatus($order, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Reviewed, PurchaseOrderStatus::Approved, PurchaseOrderStatus::Sent],
            'Solo se anula una orden sin mercancía recibida.');
        $reason = $this->requiredText($reason, 'reason', 'Escribe el motivo de la anulación.');

        DB::transaction(function () use ($order, $reason): void {
            $this->releaseUnreceived($order);
            $this->transition($order, PurchaseOrderStatus::Voided, PurchaseOrderLogAction::Voided, $reason, ['closing_reason' => $reason]);
        });
        $this->notices->voided($order, $reason);

        return $order;
    }

    /** El proveedor no entregará lo que falta: se cierra y lo no recibido vuelve a Por comprar (caja menor u otra orden). */
    public function closeWithShortages(PurchaseOrder $order, ?string $reason): PurchaseOrder
    {
        $this->ensureStatus($order, [PurchaseOrderStatus::Approved, PurchaseOrderStatus::Sent, PurchaseOrderStatus::PartiallyReceived],
            'Solo se cierra con faltantes una orden aprobada que espera mercancía.');
        $reason = $this->requiredText($reason, 'reason', 'Escribe por qué se cierra con faltantes.');

        DB::transaction(function () use ($order, $reason): void {
            $this->releaseUnreceived($order);
            $this->transition($order, PurchaseOrderStatus::ClosedWithShortages, PurchaseOrderLogAction::ClosedWithShortages, $reason, ['closing_reason' => $reason]);
        });

        return $order;
    }

    /** Envía (o reenvía) la orden aprobada al proveedor con el PDF adjunto. */
    public function send(PurchaseOrder $order, ?string $email): PurchaseOrder
    {
        $this->ensureStatus($order, [PurchaseOrderStatus::Approved, PurchaseOrderStatus::Sent, PurchaseOrderStatus::PartiallyReceived],
            'Solo se envía una orden aprobada.');
        $email = trim((string) $email);

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['email' => 'Escribe un correo válido del proveedor.']);
        }

        try {
            Mail::to($email)->send(new PurchaseOrderMail($order));
        } catch (\Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['email' => 'No se pudo enviar el correo. Revisa la dirección o intenta más tarde.']);
        }

        $status = $order->status === PurchaseOrderStatus::Approved ? PurchaseOrderStatus::Sent : $order->status;
        $this->transition($order, $status, PurchaseOrderLogAction::Sent, "Enviada a {$email}.", ['sent_by' => auth()->id(), 'sent_at' => now(), 'sent_to' => $email]);

        return $order;
    }

    /** Tope del FO-300-01 con el total de la orden y lo acumulado del mes con el proveedor (bloquea sin vinculación). */
    public function providerCheck(PurchaseOrder $order): ProviderPurchaseCheck
    {
        $linkage = $this->rules->linkage($order->provider_id);

        if ($linkage === null) {
            return new ProviderPurchaseCheck(ProviderPurchaseStatus::Blocked, 'El proveedor no tiene vinculación administrativa.');
        }

        return $this->providerRules->evaluate($linkage, (float) $order->total, (float) $this->rules->monthAccumulated($order), $order->order_date);
    }

    /** Lo pedido y no recibido deja de estar comprometido: vuelve a Por comprar en las requisiciones. */
    private function releaseUnreceived(PurchaseOrder $order): void
    {
        PurchaseOrderSource::query()->whereHas('purchaseOrderItem', fn ($query) => $query->where('purchase_order_id', $order->id))
            ->get()->each(fn (PurchaseOrderSource $source) => $source->update(['quantity' => $source->received_quantity]));
    }

    /**
     * @param  list<PurchaseOrderStatus>  $allowed
     */
    private function ensureStatus(PurchaseOrder $order, array $allowed, string $message): void
    {
        if (! in_array($order->status, $allowed, true)) {
            throw ValidationException::withMessages(['purchase_order' => $message]);
        }
    }

    private function requiredText(?string $text, string $field, string $message): string
    {
        if (blank($text)) {
            throw ValidationException::withMessages([$field => $message]);
        }

        return trim((string) $text);
    }

    /** @param array<string, mixed> $attributes */
    private function transition(PurchaseOrder $order, PurchaseOrderStatus $status, PurchaseOrderLogAction $action, ?string $comment, array $attributes = []): void
    {
        DB::transaction(function () use ($order, $status, $action, $comment, $attributes): void {
            $order->update(['status' => $status, ...$attributes]);
            $order->logs()->create(['action' => $action, 'comment' => $comment]);
        });
    }
}
