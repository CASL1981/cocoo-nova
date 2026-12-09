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

    /**
     * Asigna el número si aún no lo tiene (idempotente: una orden ya numerada se devuelve tal cual).
     *
     * Número = prefijo + consecutivo (ej. prefijo "OC-" y consecutivo 3282 → "OC-3282"; prefijo vacío → "3282").
     * Al terminar, el consecutivo guardado queda en el número usado + 1.
     *
     * @return PurchaseOrder la misma orden, ya con su número
     */
    public function execute(PurchaseOrder $order): PurchaseOrder
    {
        if ($order->number !== null) {
            return $order;
        }

        DB::transaction(function () use ($order): void {
            // Se lee el consecutivo directamente de la tabla `settings` con bloqueo de fila (lockForUpdate): el valor
            // en memoria de AdministrativeSettings podría estar desactualizado si otra petición acaba de numerar.
            // El payload se guarda como JSON (ej. "3282"); si la fila no existe se usa el valor del objeto de parámetros.
            $row = DB::table('settings')->where('group', 'administrative')->where('name', 'purchase_order_next_number')->lockForUpdate()->first();
            $next = $row !== null ? (int) json_decode((string) $row->payload) : $this->settings->purchase_order_next_number;

            // Si alguien ajustó el consecutivo por debajo de un número ya usado, se salta hasta uno libre.
            while (PurchaseOrder::withTrashed()->where('number', $this->settings->purchase_order_prefix.$next)->exists()) {
                $next++;
            }

            $order->update(['number' => $this->settings->purchase_order_prefix.$next]);

            // El siguiente consecutivo disponible queda en el número usado + 1 (ej. se usó 3282 → queda 3283).
            DB::table('settings')->where('group', 'administrative')->where('name', 'purchase_order_next_number')
                ->update(['payload' => json_encode($next + 1)]);
        });

        // Recarga los parámetros en memoria para que reflejen el consecutivo recién actualizado en la base.
        $this->settings->refresh();

        return $order;
    }

    /**
     * Indica si el número se asigna en el momento recibido, según el parámetro purchase_order_number_on.
     *
     * @param  string  $moment  'create' (al crear la orden) o 'approve' (al aprobarla)
     * @return bool true si el parámetro coincide con ese momento
     */
    public function assignsOn(string $moment): bool
    {
        return $this->settings->purchase_order_number_on === $moment;
    }
}
