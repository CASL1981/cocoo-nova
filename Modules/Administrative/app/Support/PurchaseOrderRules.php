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
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Models\PurchaseOrderSource;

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

    public function isApprover(User $user): bool
    {
        return (bool) $this->approvalProcess()?->isApprover($user);
    }

    /** @return Collection<int, User> Usuarios activos que hoy pueden aprobar. */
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

    /** Correo propuesto para enviar la orden al proveedor. */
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

    /** Total con IVA de las demás órdenes del proveedor en el mes de la orden (revisadas en adelante): tope del FO-300-01. */
    public function monthAccumulated(PurchaseOrder $order): int
    {
        return (int) PurchaseOrder::query()->where('provider_id', $order->provider_id)->whereKeyNot($order->id)
            ->whereIn('status', PurchaseOrderStatus::committed())
            ->whereYear('order_date', $order->order_date->year)->whereMonth('order_date', $order->order_date->month)
            ->sum('total');
    }
}
