<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Actions\Signatures\RecordElectronicSignature;
use App\Enums\ProviderPurchaseStatus;
use App\Enums\SignatureStep;
use App\Models\User;
use App\Support\ProviderPurchaseCheck;
use App\Support\ProviderPurchaseRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Enums\PurchaseOrderLogAction;
use Modules\Administrative\App\Enums\PurchaseOrderStatus;
use Modules\Administrative\App\Mail\PurchaseOrderMail;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Models\PurchaseOrderItem;
use Modules\Administrative\App\Models\PurchaseOrderSource;
use Modules\Administrative\App\Settings\AdministrativeSettings;
use Modules\Administrative\App\Support\PurchaseOrderNotices;
use Modules\Administrative\App\Support\PurchaseOrderRules;

/**
 * Punto único del ciclo de una orden de compra (paso 10, decisiones del 2026-11-20):
 * Borrador → Revisada → Aprobada → Enviada → (recepciones en ReceivePurchases) · Cerrada con faltantes · Anulada.
 * Un faltante también se libera por línea (releaseShortage) sin cerrar la orden.
 *
 * - Revisar exige líneas; aprobar exige además que todas tengan precio y aplica el tope del FO-300-01
 *   (ProviderPurchaseRules): bloquea con el formato vencido o la vinculación inactiva, y sobre el tope sin formato
 *   permite con alerta y marca la vinculación. Aprueba el director del proceso Administrativo (lo valida la Policy).
 * - El número se asigna al aprobar si así está configurado.
 * - Devolver a borrador y anular piden comentario o motivo. Anular solo sin recepciones; cerrar con faltantes deja
 *   lo pedido en lo recibido y el resto vuelve a "Por comprar" (suele comprarse por caja menor).
 * - Enviar: botón manual al correo del contacto comercial (editable), con el PDF adjunto; se puede reenviar.
 * - Firma electrónica configurable (2026-11-24, apagada por defecto): encendida, revisar y aprobar registran la firma
 *   (la pantalla ya reautenticó con la contraseña) y devolver a borrador las anula.
 */
final class PurchaseOrderWorkflow
{
    public function __construct(
        private readonly PurchaseOrderRules $rules,
        private readonly ProviderPurchaseRules $providerRules,
        private readonly AssignPurchaseOrderNumber $numbers,
        private readonly PurchaseOrderNotices $notices,
        private readonly AdministrativeSettings $settings,
        private readonly RecordElectronicSignature $signatures,
    ) {}

    /**
     * Indica si revisar y aprobar se firman electrónicamente (Parámetros del proceso; false por defecto).
     */
    public function signsElectronically(): bool
    {
        return $this->settings->purchase_order_electronic_signature;
    }

    /**
     * Marca la orden como Revisada (Borrador → Revisada) con quién y cuándo, y registra la firma de revisión si la
     * firma electrónica está activa. Avisa a los aprobadores.
     *
     * @return PurchaseOrder la orden Revisada
     *
     * @throws ValidationException si no está en Borrador o no tiene líneas
     */
    public function review(PurchaseOrder $order): PurchaseOrder
    {
        $this->ensureStatus($order, [PurchaseOrderStatus::Draft], 'Solo se revisa una orden en borrador.');

        if ($order->items()->doesntExist()) {
            throw ValidationException::withMessages(['purchase_order' => 'La orden no tiene líneas.']);
        }

        DB::transaction(function () use ($order): void {
            $this->transition($order, PurchaseOrderStatus::Reviewed, PurchaseOrderLogAction::Reviewed, null, ['reviewed_by' => auth()->id(), 'reviewed_at' => now()]);
            $this->sign($order, SignatureStep::PurchaseOrderReview);
        });
        $this->notices->reviewed($order);

        return $order;
    }

    /**
     * Aprueba la orden. Devuelve el resultado del tope del FO-300-01 para mostrar la alerta (FormRequired) o null.
     *
     * Con FormRequired (compra sobre el tope del FO-300-01 sin formato vigente) la orden se aprueba igual, el mensaje queda en el
     * historial y la vinculación del proveedor se marca como "requiere FO-300-01". Asigna el número si el parámetro
     * dice 'approve' y registra la firma de aprobación si la firma electrónica está activa.
     *
     * @return ?ProviderPurchaseCheck el resultado con la alerta, o null si no hay nada que advertir
     *
     * @throws ValidationException si no está Revisada, alguna línea tiene precio ≤ 0 o el tope del FO-300-01 bloquea
     *                             la compra (formato vencido, vinculación inactiva o inexistente)
     */
    public function approve(PurchaseOrder $order): ?ProviderPurchaseCheck
    {
        $this->ensureStatus($order, [PurchaseOrderStatus::Reviewed], 'Solo se aprueba una orden revisada.');

        // Precio 0 = la línea quedó sin precio de lista al generarse.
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

            $this->sign($order, SignatureStep::PurchaseOrderApproval);
        });

        $this->notices->approved($order);

        return $check->status === ProviderPurchaseStatus::FormRequired ? $check : null;
    }

    /**
     * Devuelve a borrador una orden revisada o aprobada que aún no se envió, con comentario obligatorio. Limpia
     * revisor y aprobador y anula sus firmas electrónicas. El número ya asignado se conserva.
     *
     * @throws ValidationException si no está Revisada ni Aprobada o falta el comentario
     */
    public function returnToDraft(PurchaseOrder $order, ?string $comment): PurchaseOrder
    {
        $this->ensureStatus($order, [PurchaseOrderStatus::Reviewed, PurchaseOrderStatus::Approved], 'Solo se devuelve una orden revisada o aprobada sin enviar.');
        $comment = $this->requiredText($comment, 'comment', 'Escribe por qué la devuelves a borrador.');

        DB::transaction(function () use ($order, $comment): void {
            $this->transition($order, PurchaseOrderStatus::Draft, PurchaseOrderLogAction::Returned, $comment,
                ['reviewed_by' => null, 'reviewed_at' => null, 'approved_by' => null, 'approved_at' => null]);
            // Las firmas de revisión y aprobación dejan de valer: la orden puede cambiar.
            $this->signatures->voidAll($order);
        });
        $this->notices->returned($order, $comment);

        return $order;
    }

    /**
     * Anula una orden sin recepciones (motivo obligatorio): lo que cubría vuelve a Por comprar. Conserva su número.
     * Se anula desde Borrador, Revisada, Aprobada o Enviada; con mercancía recibida (Recibida parcial) ya no.
     *
     * @throws ValidationException si el estado no lo permite o falta el motivo
     */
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

    /**
     * El proveedor no entregará lo que falta: se cierra y lo no recibido vuelve a Por comprar (caja menor u otra orden).
     *
     * Por línea: faltante liberado += pendiente (pedido − recibido − ya liberado). Ej. pedido 10, recibido 6 → se
     * liberan 4 y esas 4 unidades vuelven a Por comprar en las requisiciones que cubría.
     *
     * @throws ValidationException si no está Aprobada, Enviada ni Recibida parcial, o falta el motivo
     */
    public function closeWithShortages(PurchaseOrder $order, ?string $reason): PurchaseOrder
    {
        $this->ensureStatus($order, [PurchaseOrderStatus::Approved, PurchaseOrderStatus::Sent, PurchaseOrderStatus::PartiallyReceived],
            'Solo se cierra con faltantes una orden aprobada que espera mercancía.');
        $reason = $this->requiredText($reason, 'reason', 'Escribe por qué se cierra con faltantes.');

        DB::transaction(function () use ($order, $reason): void {
            // Cada línea con algo pendiente queda con su faltante liberado (se ve en el detalle de la orden).
            $order->items()->get()->filter(fn (PurchaseOrderItem $item) => $item->pendingQuantity() > 0)
                ->each(fn (PurchaseOrderItem $item) => $item->update(['released_quantity' => $item->released_quantity + $item->pendingQuantity(), 'release_reason' => $reason]));
            $this->releaseUnreceived($order);
            $this->transition($order, PurchaseOrderStatus::ClosedWithShortages, PurchaseOrderLogAction::ClosedWithShortages, $reason, ['closing_reason' => $reason]);
        });

        return $order;
    }

    /**
     * Libera el faltante de UNA línea (decisión del 2026-11-24): el proveedor no entregará lo que falta de ese artículo
     * y C.U. Lo no recibido vuelve a Por comprar en las requisiciones que cubre (para caja menor u otra orden); la
     * orden sigue abierta para las demás líneas y, si ya no queda nada pendiente, pasa sola a Cerrada con faltantes.
     *
     * @return PurchaseOrder la orden de la línea (posiblemente ya Cerrada con faltantes)
     *
     * @throws ValidationException si la línea no tiene orden, la orden no espera mercancía, falta el motivo o la línea
     *                             no tiene nada pendiente
     */
    public function releaseShortage(PurchaseOrderItem $item, ?string $reason): PurchaseOrder
    {
        $item->loadMissing(['purchaseOrder', 'servicePoint:id,code']);
        $order = $item->purchaseOrder ?? throw ValidationException::withMessages(['purchase_order' => 'La línea no pertenece a una orden.']);
        $this->ensureStatus($order, [PurchaseOrderStatus::Approved, PurchaseOrderStatus::Sent, PurchaseOrderStatus::PartiallyReceived],
            'Solo se libera el faltante de una orden aprobada que espera mercancía.');
        $reason = $this->requiredText($reason, 'reason', 'Escribe por qué se libera el faltante.');
        $pending = $item->pendingQuantity();

        if ($pending === 0) {
            throw ValidationException::withMessages(['reason' => 'La línea no tiene nada pendiente por recibir.']);
        }

        DB::transaction(function () use ($order, $item, $reason, $pending): void {
            $item->update(['released_quantity' => $item->released_quantity + $pending, 'release_reason' => $reason]);
            // Cada fuente queda cubriendo solo lo ya recibido: el resto deja de contar como pedido y vuelve a Por comprar.
            $item->sources()->get()->each(fn (PurchaseOrderSource $source) => $source->update(['quantity' => $source->received_quantity]));
            $order->logs()->create(['action' => PurchaseOrderLogAction::ShortageReleased,
                'comment' => "{$item->description}".($item->servicePoint?->code ? " (C.U. {$item->servicePoint->code})" : '')." · {$pending} unidad(es). {$reason}"]);

            if ($order->items()->get()->every(fn (PurchaseOrderItem $line) => $line->pendingQuantity() === 0)) {
                $this->transition($order, PurchaseOrderStatus::ClosedWithShortages, PurchaseOrderLogAction::ClosedWithShortages,
                    'Sin pendientes: se liberaron los faltantes por línea.', ['closing_reason' => 'Faltantes liberados por línea.']);
            }
        });

        return $order;
    }

    /**
     * Registra la firma del paso si la firma electrónica de órdenes está activa y hay un usuario autenticado. La
     * contraseña ya la confirmó la pantalla (SignsElectronically); aquí solo se guarda la evidencia.
     */
    private function sign(PurchaseOrder $order, SignatureStep $step): void
    {
        $user = auth()->user();

        if ($this->signsElectronically() && $user instanceof User) {
            $this->signatures->execute($order, $step, $user);
        }
    }

    /**
     * Envía (o reenvía) la orden aprobada al proveedor con el PDF adjunto. La primera vez pasa de Aprobada a Enviada;
     * un reenvío conserva el estado (Enviada o Recibida parcial) y solo actualiza destinatario, fecha y quién envió.
     *
     * @param  ?string  $email  correo de destino (la pantalla propone el del contacto comercial y se puede cambiar)
     *
     * @throws ValidationException si la orden no está aprobada o posterior, el correo no es válido o el envío falla
     *                             (el error real se reporta al log)
     */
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

    /**
     * Tope del FO-300-01 con el total de la orden y lo acumulado del mes con el proveedor (bloquea sin vinculación).
     *
     * ProviderPurchaseRules::evaluate compara el total de la orden (con IVA) más el acumulado del mes (total de las
     * demás órdenes del proveedor en el mismo mes, de Revisada en adelante y sin Anuladas,
     * PurchaseOrderRules::monthAccumulated) contra el tope = SMMLV del año de la orden × múltiplo de Datos de la
     * empresa (hoy 2 SMMLV).
     *
     * @return ProviderPurchaseCheck estado (permitido, requiere formato o bloqueado) y mensaje
     */
    public function providerCheck(PurchaseOrder $order): ProviderPurchaseCheck
    {
        $linkage = $this->rules->linkage($order->provider_id);

        if ($linkage === null) {
            return new ProviderPurchaseCheck(ProviderPurchaseStatus::Blocked, 'El proveedor no tiene vinculación administrativa.');
        }

        return $this->providerRules->evaluate($linkage, (float) $order->total, (float) $this->rules->monthAccumulated($order), $order->order_date);
    }

    /**
     * Lo pedido y no recibido deja de estar comprometido: vuelve a Por comprar en las requisiciones. Cada fuente de la
     * orden queda con cantidad = lo recibido (ej. cubría 5 y llegaron 2 → queda en 2; los otros 3 vuelven a pedirse).
     */
    private function releaseUnreceived(PurchaseOrder $order): void
    {
        PurchaseOrderSource::query()->whereHas('purchaseOrderItem', fn ($query) => $query->where('purchase_order_id', $order->id))
            ->get()->each(fn (PurchaseOrderSource $source) => $source->update(['quantity' => $source->received_quantity]));
    }

    /**
     * Exige que la orden esté en uno de los estados permitidos.
     *
     * @param  list<PurchaseOrderStatus>  $allowed
     *
     * @throws ValidationException con `$message` si no lo está
     */
    private function ensureStatus(PurchaseOrder $order, array $allowed, string $message): void
    {
        if (! in_array($order->status, $allowed, true)) {
            throw ValidationException::withMessages(['purchase_order' => $message]);
        }
    }

    /**
     * Texto obligatorio (comentario o motivo), devuelto sin espacios en los extremos.
     *
     * @throws ValidationException con `$message` en el campo `$field` si está vacío
     */
    private function requiredText(?string $text, string $field, string $message): string
    {
        if (blank($text)) {
            throw ValidationException::withMessages([$field => $message]);
        }

        return trim((string) $text);
    }

    /**
     * Cambia el estado de la orden junto con otros atributos y deja el registro en su historial, en una transacción.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function transition(PurchaseOrder $order, PurchaseOrderStatus $status, PurchaseOrderLogAction $action, ?string $comment, array $attributes = []): void
    {
        DB::transaction(function () use ($order, $status, $action, $comment, $attributes): void {
            $order->update(['status' => $status, ...$attributes]);
            $order->logs()->create(['action' => $action, 'comment' => $comment]);
        });
    }
}
