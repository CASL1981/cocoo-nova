<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Settings\AdministrativeSettings;

/**
 * Asigna el número de una orden de compra: prefijo configurable (vacío = solo el número) + el siguiente consecutivo,
 * que continúa el del sistema anterior y no se reinicia cada año (decisiones del 2026-11-20). Bloquea la fila del
 * parámetro dentro de la transacción para que dos personas no tomen el mismo número. Un número asignado no se reutiliza.
 */
final class AssignPurchaseOrderNumber
{
    public function __construct(private readonly AdministrativeSettings $settings) {}

    /** Asigna el número si aún no lo tiene (idempotente). */
    public function execute(PurchaseOrder $order): PurchaseOrder
    {
        if ($order->number !== null) {
            return $order;
        }

        DB::transaction(function () use ($order): void {
            $row = DB::table('settings')->where('group', 'administrative')->where('name', 'purchase_order_next_number')->lockForUpdate()->first();
            $next = $row !== null ? (int) json_decode((string) $row->payload) : $this->settings->purchase_order_next_number;

            // Si alguien ajustó el consecutivo por debajo de un número ya usado, se salta hasta uno libre.
            while (PurchaseOrder::withTrashed()->where('number', $this->settings->purchase_order_prefix.$next)->exists()) {
                $next++;
            }

            $order->update(['number' => $this->settings->purchase_order_prefix.$next]);

            DB::table('settings')->where('group', 'administrative')->where('name', 'purchase_order_next_number')
                ->update(['payload' => json_encode($next + 1)]);
        });

        $this->settings->refresh();

        return $order;
    }

    /** El número se asigna en este momento ('create' o 'approve') según los parámetros. */
    public function assignsOn(string $moment): bool
    {
        return $this->settings->purchase_order_number_on === $moment;
    }
}
