<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Support;

use App\Models\User;
use App\Notifications\SystemNotice;
use App\Support\Notifier;
use Modules\Administrative\App\Models\PurchaseOrder;

/**
 * Avisos de las órdenes de compra (campana): revisada → quienes aprueban; aprobada, devuelta o anulada → quien la
 * creó; mercancía recibida → Administrativa (cargos de los parámetros del proceso). Se llaman después de guardar.
 */
final class PurchaseOrderNotices
{
    public function __construct(
        private readonly PurchaseOrderRules $rules,
        private readonly RequisitionReviewRules $requisitionRules,
    ) {}

    /**
     * Orden revisada: avisa a los aprobadores (director del proceso Administrativo y reemplazos vigentes), excepto a
     * quien hizo la revisión, con el total de la orden en pesos.
     */
    public function reviewed(PurchaseOrder $order): void
    {
        Notifier::send($this->rules->approvers()->reject(fn (User $user) => $user->id === auth()->id()), new SystemNotice(
            'Orden de compra por aprobar',
            "La orden {$order->displayNumber()} de {$order->provider_name} por $ ".number_format($order->total, 0, ',', '.').' está revisada y espera tu aprobación.',
            route('purchase-orders.show', $order), 'bi-receipt',
        ));
    }

    /** Orden aprobada: avisa a quien la creó que ya puede enviarla al proveedor. */
    public function approved(PurchaseOrder $order): void
    {
        $this->toCreator($order, 'Orden de compra aprobada', "La orden {$order->displayNumber()} de {$order->provider_name} fue aprobada: ya puedes enviarla al proveedor.", 'bi-check2-circle');
    }

    /** Orden devuelta a borrador: avisa a quien la creó, con el motivo ($comment). */
    public function returned(PurchaseOrder $order, string $comment): void
    {
        $this->toCreator($order, 'Orden de compra devuelta', "La orden {$order->displayNumber()} volvió a borrador. Motivo: {$comment}", 'bi-arrow-counterclockwise');
    }

    /** Orden anulada: avisa a quien la creó, con el motivo de la anulación. */
    public function voided(PurchaseOrder $order, string $reason): void
    {
        $this->toCreator($order, 'Orden de compra anulada', "La orden {$order->displayNumber()} fue anulada. Motivo: {$reason}", 'bi-x-circle');
    }

    /**
     * Mercancía recibida: avisa a los gestores de Administrativa (RequisitionReviewRules::managers()) para que
     * entreguen lo recibido a las requisiciones.
     */
    public function received(PurchaseOrder $order): void
    {
        Notifier::send($this->requisitionRules->managers(), new SystemNotice(
            'Mercancía recibida',
            "Se registró mercancía de la orden {$order->displayNumber()} ({$order->provider_name}): ya se puede entregar a las requisiciones.",
            route('purchase-orders.show', $order), 'bi-box-seam',
        ));
    }

    /**
     * Aviso al creador de la orden (userstamp created_by). No se envía si la orden no tiene creador, si el usuario ya
     * no existe o si el creador es quien hace la acción (no se avisa a sí mismo).
     */
    private function toCreator(PurchaseOrder $order, string $title, string $message, string $icon): void
    {
        $creator = $order->created_by !== null ? User::query()->find($order->created_by) : null;

        if ($creator === null || $creator->id === auth()->id()) {
            return;
        }

        Notifier::send([$creator], new SystemNotice($title, $message, route('purchase-orders.show', $order), $icon));
    }
}
