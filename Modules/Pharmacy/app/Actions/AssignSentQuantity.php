<?php

declare(strict_types=1);

namespace Modules\Pharmacy\App\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Pharmacy\App\Enums\PendingItemStatus;
use Modules\Pharmacy\App\Models\InventoryBalance;
use Modules\Pharmacy\App\Models\PendingItem;

/**
 * Asignación de cantidades enviadas por Oficina Principal (punto único de sus reglas).
 *
 * - Asignar: lo digitado se suma a lo ya enviado y se descuenta del saldo del código
 *   genérico en la carga de inventario vigente; no se puede asignar más que el saldo.
 * - Estado resultante: enviado ≥ solicitado → Cumplido (fecha de envío y días);
 *   enviado > 0 → Parcial; 0 → Pendiente.
 * - Corregir: fija el total enviado correcto. Un aumento se valida y descuenta del saldo;
 *   una disminución devuelve al saldo solo las unidades que este ítem descontó de la carga
 *   vigente (load_assigned_quantity); lo enviado antes de esa carga ya lo reflejó el ERP.
 *   No se corrige un ítem con TB: primero se quita el TB.
 * - Marcar Pendiente: cambia el estado sin tocar lo ya enviado.
 *
 * Saldo de un genérico = Σ(available_quantity − assigned_quantity) de las filas de la
 * carga vigente (pharmacy_inventory_balances) homologadas con ese generic_code.
 * Ej.: ítems ERP 101 (disponible 50, asignado 20) y 102 (disponible 30, asignado 0)
 * del genérico G1 → saldo = 30 + 30 = 60.
 *
 * La usan las pantallas de Asignación (inventory-balances.assignment: assign y markPending,
 * permiso inventory-balances-process) y Consulta de ítems (pendings.items: correct,
 * permiso inventory-balances-reverse). Cada operación corre en una transacción y bloquea
 * el ítem y las filas de saldo (lockForUpdate) para que dos usuarios no asignen el mismo saldo.
 *
 * Los errores de negocio se lanzan como ValidationException sobre el campo "quantity".
 */
final class AssignSentQuantity
{
    /**
     * Suma $quantity a lo ya enviado del ítem y la descuenta del saldo del genérico.
     *
     * Rechaza si la cantidad es menor que 1, si el ítem ya no es asignable (no está en
     * Sin revisión/Pendiente/Parcial o su pendiente no está Terminado) o si el saldo no alcanza.
     * La fecha de envío queda en hoy.
     * Ej.: solicitado 10, enviado 4, se asignan 6 → enviado 10, saldo −6, Cumplido.
     * Devuelve el ítem con estado, enviado, fecha y días recalculados.
     */
    public function assign(PendingItem $item, int $quantity): PendingItem
    {
        if ($quantity < 1) {
            $this->fail('La cantidad enviada debe ser mayor que cero.');
        }

        return DB::transaction(function () use ($item, $quantity): PendingItem {
            $item = $this->lockedItem($item);

            if (! $item->isAssignable()) {
                $this->fail('El ítem ya no está disponible para asignación.');
            }

            $this->consume($item->generic_code, $quantity);
            $this->trackLoadAssigned($item, $quantity);

            return $this->applyTotal($item, ($item->send_quantity ?? 0) + $quantity, CarbonImmutable::today());
        });
    }

    /**
     * Corrige el enviado: $total es el TOTAL correcto, no una cantidad a sumar.
     *
     * Solo para ítems con enviado > 0 que no estén Agotados. Diferencia = total − enviado actual:
     * - Diferencia > 0 (faltó registrar): se descuenta del saldo como una asignación nueva
     *   y la fecha de envío pasa a hoy. Ej.: enviado 5, total 8 → consume 3 del saldo.
     * - Diferencia < 0 (se registró de más): devuelve al saldo como máximo lo que este ítem descontó de la
     *   carga vigente (load_assigned_quantity, si load_assigned_at es esa carga); lo enviado antes de la carga
     *   ya lo descontó el ERP en su archivo y no se devuelve.
     *   Ej.: 10 enviados antes de la carga y 2 después (enviado 12, descontado de la carga 2); corregir a 0
     *   devuelve 2, no 12. Enviado 8 después de la carga, total 5 → devuelve 3.
     * - Total 0: el ítem vuelve a Pendiente sin enviado, fecha ni días.
     * En una disminución se conserva la fecha de envío original. Con TB asignado no se corrige (decisión del
     * 2026-12-09): el TB solo corresponde a ítems Cumplidos y una corrección podría dejarlo Parcial.
     */
    public function correct(PendingItem $item, int $total): PendingItem
    {
        if ($total < 0) {
            $this->fail('La cantidad enviada no puede ser negativa.');
        }

        return DB::transaction(function () use ($item, $total): PendingItem {
            $item = $this->lockedItem($item);
            $current = $item->send_quantity ?? 0;

            if ($current === 0 || $item->isOutOfStock()) {
                $this->fail('Solo se corrige el enviado de ítems con cantidad asignada.');
            }

            if ($item->doc_number !== null) {
                $this->fail('El ítem tiene TB: quítelo antes de corregir el enviado.');
            }

            $difference = $total - $current;

            if ($difference > 0) {
                $this->consume($item->generic_code, $difference);
                $this->trackLoadAssigned($item, $difference);

                return $this->applyTotal($item, $total, CarbonImmutable::today());
            }

            if ($difference < 0) {
                $returned = min(-$difference, $this->returnableFromCurrentLoad($item));

                if ($returned > 0) {
                    $this->release($item->generic_code, $returned);
                    $item->load_assigned_quantity -= $returned;
                }
            }

            return $this->applyTotal($item, $total, $item->date_send ?? CarbonImmutable::today());
        });
    }

    /**
     * Marca el ítem como Pendiente (Oficina Principal no puede enviarlo ahora).
     * No toca enviado, fecha ni saldo; exige que el ítem siga siendo asignable.
     */
    public function markPending(PendingItem $item): PendingItem
    {
        return DB::transaction(function () use ($item): PendingItem {
            $item = $this->lockedItem($item);

            if (! $item->isAssignable()) {
                $this->fail('El ítem ya no está disponible para asignación.');
            }

            $item->update(['status' => PendingItemStatus::Pending]);

            return $item;
        });
    }

    /** Relee el ítem bloqueado (con el estado de su pendiente) para trabajar con datos frescos. */
    private function lockedItem(PendingItem $item): PendingItem
    {
        return PendingItem::query()->with('pending:id,status')->lockForUpdate()->findOrFail($item->id);
    }

    /**
     * Fija el total enviado y recalcula estado, fecha de envío y días.
     *
     * - Total 0 → Pendiente, con enviado, fecha y días en null.
     * - Total ≥ solicitado → Cumplido y number_day = días calendario entre el día de
     *   creación del ítem y la fecha de envío (ambos a medianoche).
     *   Ej.: creado el 01/03 a las 17:00, enviado el 04/03 → 3 días.
     * - En otro caso → Parcial y number_day en null (solo se mide al cumplir).
     */
    private function applyTotal(PendingItem $item, int $total, CarbonImmutable $dateSend): PendingItem
    {
        if ($total === 0) {
            $item->update(['send_quantity' => null, 'date_send' => null, 'number_day' => null, 'status' => PendingItemStatus::Pending]);

            return $item;
        }

        $fulfilled = $total >= $item->quantity;

        $item->update([
            'send_quantity' => $total,
            'date_send' => $dateSend->toDateString(),
            // Días entre el registro del ítem y el envío; solo al quedar Cumplido.
            'number_day' => $fulfilled ? (int) abs($item->created_at->startOfDay()->diffInDays($dateSend->startOfDay())) : null,
            'status' => $fulfilled ? PendingItemStatus::Fulfilled : PendingItemStatus::Partial,
        ]);

        return $item;
    }

    /**
     * Descuenta del saldo del genérico, recorriendo sus ítems del ERP en orden de id.
     *
     * Primero valida que el saldo total alcance; luego llena cada fila hasta agotar su saldo.
     * Ej.: pedir 40 con filas A (saldo 30) y B (saldo 25) → A asigna 30 y B asigna 10.
     * Solo cuentan las filas homologadas (con product_id).
     */
    private function consume(string $genericCode, int $quantity): void
    {
        $balances = InventoryBalance::query()->matched()->where('generic_code', $genericCode)
            ->orderBy('id')->lockForUpdate()->get();

        $available = $balances->sum(fn (InventoryBalance $balance) => $balance->balance());

        if ($available < $quantity) {
            $this->fail("Saldo insuficiente: el disponible para el genérico es {$available}.");
        }

        foreach ($balances as $balance) {
            $take = min($balance->balance(), $quantity);

            if ($take > 0) {
                $balance->increment('assigned_quantity', $take);
                $quantity -= $take;
            }

            if ($quantity === 0) {
                break;
            }
        }
    }

    /**
     * Devuelve unidades al saldo del genérico (hasta lo asignado en la carga vigente).
     *
     * Recorre en orden inverso al consumo (id descendente) restando de assigned_quantity.
     * Si lo asignado no alcanza, el sobrante se ignora sin error.
     * Ej.: devolver 15 con A (asignado 30) y B (asignado 10) → B queda en 0 y A en 25.
     */
    private function release(string $genericCode, int $quantity): void
    {
        $balances = InventoryBalance::query()->matched()->where('generic_code', $genericCode)
            ->where('assigned_quantity', '>', 0)->orderByDesc('id')->lockForUpdate()->get();

        foreach ($balances as $balance) {
            $give = min($balance->assigned_quantity, $quantity);
            $balance->decrement('assigned_quantity', $give);
            $quantity -= $give;

            if ($quantity === 0) {
                break;
            }
        }
    }

    /**
     * Suma $quantity a lo que el ítem descontó de la carga vigente. Si lo anotado era de una carga anterior,
     * arranca de cero: esa carga ya no existe y el ERP reflejó esos envíos en el archivo nuevo.
     * Ej.: anotado 4 de la carga del 01/03; la vigente es del 10/03 y se asignan 2 → anotado 2 (carga 10/03).
     * Queda en el modelo; lo guarda applyTotal().
     */
    private function trackLoadAssigned(PendingItem $item, int $quantity): void
    {
        $loadAt = InventoryBalance::currentLoadAt();

        $item->load_assigned_quantity = ($this->isCurrentLoad($item, $loadAt) ? $item->load_assigned_quantity : 0) + $quantity;
        $item->load_assigned_at = $loadAt;
    }

    /** Unidades que el ítem descontó de la carga vigente y por tanto se pueden devolver (0 si eran de otra carga). */
    private function returnableFromCurrentLoad(PendingItem $item): int
    {
        return $this->isCurrentLoad($item, InventoryBalance::currentLoadAt()) ? $item->load_assigned_quantity : 0;
    }

    /** Lo anotado en el ítem pertenece a la carga $loadAt (la vigente). */
    private function isCurrentLoad(PendingItem $item, ?CarbonImmutable $loadAt): bool
    {
        return $loadAt !== null && $item->load_assigned_at !== null && $item->load_assigned_at->equalTo($loadAt);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['quantity' => $message]);
    }
}
