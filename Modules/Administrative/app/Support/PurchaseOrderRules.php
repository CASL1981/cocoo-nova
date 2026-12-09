<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Support;

use App\Enums\ProviderContactRole;
use App\Enums\ProviderScope;
use App\Models\Process;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Administrative\App\Enums\PurchaseOrderStatus;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Models\PurchaseOrderSource;
use Modules\Administrative\App\Models\RequisitionItem;

/**
 * Reglas compartidas de las órdenes de compra (decisiones del 2026-11-20).
 *
 * - Aprueba el director del proceso Administrativo o su reemplazo vigente (Procesos y reemplazos), igual que los
 *   proveedores administrativos: no hay permiso de rol para aprobar.
 * - El correo de envío es el del contacto comercial del FO-300-01 vigente: representante de ventas, si no el jefe
 *   comercial y, si no hay, el correo general del proveedor.
 * - Lo pedido en órdenes vigentes y aún no recibido no se vuelve a pedir.
 */
final class PurchaseOrderRules
{
    /** Proceso cuyo director aprueba las órdenes de compra. */
    public function approvalProcess(): ?Process
    {
        return Process::named(ProviderScope::Administrative->processName());
    }

    /**
     * El usuario puede aprobar órdenes hoy: es el director del proceso Administrativo o un reemplazo vigente con
     * alcance "todas las funciones". Si el proceso no existe, nadie aprueba (false).
     */
    public function isApprover(User $user): bool
    {
        return (bool) $this->approvalProcess()?->isApprover($user);
    }

    /**
     * Usuarios que hoy pueden aprobar (destinatarios del aviso "orden por aprobar"); colección vacía si el proceso
     * Administrativo no existe.
     *
     * @return Collection<int, User> Usuarios activos que hoy pueden aprobar.
     */
    public function approvers(): Collection
    {
        $ids = $this->approvalProcess()?->approverIds() ?? [];

        return User::query()->whereKey($ids)->get();
    }

    /** Vinculación administrativa del proveedor (condición y plazo de pago, tope del FO-300-01). */
    public function linkage(int $providerId): ?ProviderLinkage
    {
        return ProviderLinkage::query()->where('provider_id', $providerId)->where('scope', ProviderScope::Administrative)->first();
    }

    /**
     * Correo propuesto para enviar la orden al proveedor, en orden de preferencia: representante de ventas del
     * FO-300-01 vigente, jefe comercial y correo general del proveedor; null si ninguno tiene correo.
     */
    public function contactEmail(Provider $provider): ?string
    {
        $provider->loadMissing('currentVersion.contacts');
        $contacts = $provider->currentVersion->contacts ?? collect();

        foreach ([ProviderContactRole::SalesRepresentative, ProviderContactRole::SalesManager] as $role) {
            $email = $contacts->first(fn ($contact) => $contact->role === $role && filled($contact->email))?->email;

            if ($email !== null) {
                return $email;
            }
        }

        return filled($provider->email) ? $provider->email : null;
    }

    /**
     * Lo pedido y aún no recibido en órdenes vigentes (no anuladas), por línea de requisición.
     *
     * Por cada fuente (línea de orden que cubre una línea de requisición): pendiente = pedido − recibido, nunca
     * negativo; se suman las fuentes de la misma línea de requisición. Ej.: pedidas 10, recibidas 4 → 6 en camino.
     * Las líneas de requisición sin órdenes no aparecen en el arreglo (se leen como 0).
     *
     * @param  iterable<int>  $requisitionItemIds
     * @return array<int, int>
     */
    public function openOrdered(iterable $requisitionItemIds): array
    {
        return PurchaseOrderSource::query()->whereIn('requisition_item_id', collect($requisitionItemIds)->all())
            ->whereHas('purchaseOrderItem.purchaseOrder', fn ($query) => $query->where('status', '!=', PurchaseOrderStatus::Voided))
            ->get()->groupBy('requisition_item_id')
            ->map(fn (Collection $sources) => (int) $sources->sum(fn (PurchaseOrderSource $source) => max(0, $source->quantity - $source->received_quantity)))
            ->all();
    }

    /**
     * Lo que falta por conseguir de cada línea de requisición en gestión de un período y una categoría, menos lo ya
     * pedido en órdenes vigentes: es lo que se puede llevar a una orden nueva o comprar por caja menor. En orden de
     * requisición (número) y de línea.
     *
     * Cantidad = máx(0, por conseguir de la línea (RequisitionItem::toProcureQuantity()) − pedido en órdenes vigentes
     * y aún no recibido). Ej.: faltan 8 por conseguir y hay 5 en camino en una orden enviada → quedan 3 sin pedir.
     * Solo devuelve las líneas con cantidad mayor que 0.
     *
     * @return Collection<int, array{item: RequisitionItem, quantity: positive-int}>
     */
    public function unordered(Period $period, string $category): Collection
    {
        $items = RequisitionItem::query()
            ->whereHas('requisition', fn ($query) => $query->where('period_id', $period->id)->where('category', $category)
                ->whereIn('status', RequisitionStatus::managed()))
            ->with(['requisition:id,service_point_id', 'requisition.servicePoint:id,type', 'article'])
            ->orderBy('requisition_id')->orderBy('id')->get();

        $open = $this->openOrdered($items->pluck('id'));

        /** @var Collection<int, array{item: RequisitionItem, quantity: positive-int}> */
        return $items->map(fn (RequisitionItem $item) => ['item' => $item, 'quantity' => max(0, $item->toProcureQuantity() - ($open[$item->id] ?? 0))])
            ->filter(fn (array $row) => $row['quantity'] > 0)->values();
    }

    /**
     * Total con IVA de las demás órdenes del proveedor en el mes de la orden (revisadas en adelante): tope del FO-300-01.
     *
     * Suma `total` de las órdenes del mismo proveedor, sin contar la propia, con fecha en el mismo año y mes y en estados
     * PurchaseOrderStatus::committed() (Revisada, Aprobada, Enviada, Recibida parcial, Recibida, Cerrada con faltantes;
     * excluye Borrador y Anulada). Ese acumulado más el total de esta orden se compara con el tope del FO-300-01
     * (múltiplo de SMMLV de Datos de la empresa) en ProviderPurchaseRules.
     */
    public function monthAccumulated(PurchaseOrder $order): int
    {
        return (int) PurchaseOrder::query()->where('provider_id', $order->provider_id)->whereKeyNot($order->id)
            ->whereIn('status', PurchaseOrderStatus::committed())
            ->whereYear('order_date', $order->order_date->year)->whereMonth('order_date', $order->order_date->month)
            ->sum('total');
    }
}
