<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Enums\ProviderScope;
use App\Enums\Status;
use App\Models\Provider;
use App\Models\ServicePoint;
use App\Settings\CompanySettings;
use App\Support\VatRates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Enums\PurchaseOrderLogAction;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Models\PurchaseOrderItem;
use Modules\Administrative\App\Support\PurchaseOrderRules;

/**
 * Edición de una orden de compra en borrador (paso 10): encabezado, precio de las líneas (se conserva el de la
 * lista como referencia), quitar líneas (lo que cubrían vuelve a Por comprar) y, en una orden libre, agregar líneas
 * con un artículo del catálogo o una descripción. También crea las órdenes libres. Recalcula los totales en pesos
 * enteros con el IVA por unidad redondeado al peso siguiente.
 */
final class ManagePurchaseOrderLines
{
    public function __construct(
        private readonly PurchaseOrderRules $rules,
        private readonly AssignPurchaseOrderNumber $numbers,
        private readonly CompanySettings $company,
    ) {}

    /**
     * Crea una orden libre (sin requisiciones) para un proveedor con vinculación administrativa activa.
     *
     * Nace en Borrador, fechada hoy, sin período ni categoría ni líneas; copia nombre y NIT del proveedor, condición y
     * plazo de pago de su vinculación, y sitio y tiempo de entrega por defecto de Datos de la empresa.
     *
     * @param  ?string  $observations  observación de la orden (vacío = null)
     * @return PurchaseOrder la orden creada (con número si el parámetro lo asigna al crear)
     *
     * @throws ValidationException si el proveedor no tiene vinculación administrativa activa
     */
    public function createFree(Provider $provider, ?string $observations = null): PurchaseOrder
    {
        if (! Provider::query()->whereKey($provider->id)->activeFor(ProviderScope::Administrative)->exists()) {
            throw ValidationException::withMessages(['provider_id' => 'El proveedor no tiene vinculación administrativa activa.']);
        }

        $linkage = $this->rules->linkage($provider->id);

        $order = DB::transaction(function () use ($provider, $linkage, $observations): PurchaseOrder {
            $order = PurchaseOrder::query()->create([
                'provider_id' => $provider->id,
                'provider_name' => $provider->name,
                'provider_nit' => $provider->identification,
                'order_date' => CarbonImmutable::today()->toDateString(),
                'payment_condition' => $linkage?->payment_condition,
                'payment_term' => $linkage?->payment_term,
                'delivery_place' => $this->company->purchaseDeliveryPlace(),
                'delivery_time' => $this->company->purchase_delivery_time,
                'observations' => filled($observations) ? trim((string) $observations) : null,
            ]);
            $order->logs()->create(['action' => PurchaseOrderLogAction::Created, 'comment' => 'Orden libre.']);

            return $order;
        });

        if ($this->numbers->assignsOn('create')) {
            $this->numbers->execute($order);
        }

        return $order;
    }

    /**
     * Encabezado editable en borrador. Los campos opcionales vacíos se guardan como null.
     *
     * @param  array{order_date: string, delivery_place: string, delivery_time?: ?string, payment_condition?: ?string, payment_term?: ?string, observations?: ?string}  $data
     * @return PurchaseOrder la orden actualizada
     *
     * @throws ValidationException si la orden no está en Borrador
     */
    public function updateHeader(PurchaseOrder $order, array $data): PurchaseOrder
    {
        $this->ensureEditable($order);
        $order->update([
            'order_date' => CarbonImmutable::parse($data['order_date'])->toDateString(),
            'delivery_place' => trim($data['delivery_place']),
            'delivery_time' => filled($data['delivery_time'] ?? null) ? trim((string) $data['delivery_time']) : null,
            'payment_condition' => filled($data['payment_condition'] ?? null) ? trim((string) $data['payment_condition']) : null,
            'payment_term' => filled($data['payment_term'] ?? null) ? trim((string) $data['payment_term']) : null,
            'observations' => filled($data['observations'] ?? null) ? trim((string) $data['observations']) : null,
        ]);

        return $order;
    }

    /**
     * Cambia el precio (antes de IVA) y la tarifa de IVA de una línea; el precio de la lista queda como referencia.
     * Recalcula la línea y los totales de la orden.
     *
     * @param  string|int|float  $unitPrice  precio unitario antes de IVA, entre 0 y 999.999.999 (se guarda con 2 decimales)
     * @param  string|int|float  $vatRate  tarifa en porcentaje (19 = 19 %); vigente en Características o la que ya tenía
     * @return PurchaseOrderItem la línea recalculada
     *
     * @throws ValidationException si la orden no está en Borrador, el precio no es válido o la tarifa no existe
     */
    public function updatePrice(PurchaseOrderItem $item, string|int|float $unitPrice, string|int|float $vatRate): PurchaseOrderItem
    {
        $order = $this->orderOf($item);
        $this->ensureEditable($order);

        // Tope de 999.999.999 por unidad: evita valores absurdos por error de digitación.
        if (! is_numeric($unitPrice) || (float) $unitPrice < 0 || (float) $unitPrice > 999_999_999) {
            throw ValidationException::withMessages(['unit_price' => 'Escribe un precio válido (antes de IVA).']);
        }

        if (! VatRates::isValid((float) $vatRate, (float) $item->vat_rate)) {
            throw ValidationException::withMessages(['vat_rate' => 'La tarifa de IVA no existe en Características.']);
        }

        DB::transaction(function () use ($item, $order, $unitPrice, $vatRate): void {
            $item->fill(['unit_price' => round((float) $unitPrice, 2), 'vat_rate' => (float) $vatRate])->recalculate()->save();
            $this->syncTotals($order);
        });

        return $item;
    }

    /**
     * Agrega una línea (orden libre o complemento de una generada): artículo del catálogo o descripción libre.
     * Con artículo, descripción, unidad y marca salen del artículo (lo digitado se ignora); sin artículo se usan los
     * textos digitados. La línea agregada no cubre requisiciones (no tiene fuentes).
     *
     * @param  array{service_point_id: int, article_id?: ?int, description?: ?string, unit?: ?string, brand?: ?string, quantity: int, unit_price: string|int|float, vat_rate: string|int|float}  $data
     * @return PurchaseOrderItem la línea creada
     *
     * @throws ValidationException si la orden no está en Borrador, el C.U. no existe, falta artículo o descripción,
     *                             la cantidad es menor que 1 o la tarifa de IVA no existe
     */
    public function addLine(PurchaseOrder $order, array $data): PurchaseOrderItem
    {
        $this->ensureEditable($order);

        if (! ServicePoint::query()->whereKey($data['service_point_id'])->exists()) {
            throw ValidationException::withMessages(['service_point_id' => 'Elige el C.U.']);
        }

        $article = filled($data['article_id'] ?? null) ? Article::query()->find($data['article_id']) : null;

        // Un artículo elegido debe existir (no eliminado) y estar activo; sin artículo, la línea es de texto libre.
        if (filled($data['article_id'] ?? null) && ($article === null || $article->status !== Status::Active)) {
            throw ValidationException::withMessages(['article_id' => 'El artículo no existe o está inactivo.']);
        }

        $description = $article !== null ? $article->name : trim((string) ($data['description'] ?? ''));

        if ($description === '') {
            throw ValidationException::withMessages(['description' => 'Elige un artículo o escribe la descripción.']);
        }

        if ((int) $data['quantity'] < 1) {
            throw ValidationException::withMessages(['quantity' => 'La cantidad debe ser mayor que cero.']);
        }

        if (! VatRates::isValid((float) $data['vat_rate'])) {
            throw ValidationException::withMessages(['vat_rate' => 'La tarifa de IVA no existe en Características.']);
        }

        return DB::transaction(function () use ($order, $data, $article, $description): PurchaseOrderItem {
            $line = $order->items()->make([
                'service_point_id' => (int) $data['service_point_id'],
                'article_id' => $article?->id,
                // Recortada a 255 caracteres, el largo de la columna.
                'description' => mb_substr($description, 0, 255),
                'unit' => $article !== null ? $article->unit : (filled($data['unit'] ?? null) ? trim((string) $data['unit']) : null),
                'brand' => $article !== null ? $article->brand : (filled($data['brand'] ?? null) ? trim((string) $data['brand']) : null),
                'quantity' => (int) $data['quantity'],
                'unit_price' => round((float) $data['unit_price'], 2),
                'vat_rate' => (float) $data['vat_rate'],
            ]);
            $line->recalculate()->save();
            $this->syncTotals($order);

            return $line;
        });
    }

    /**
     * Quita una línea del borrador: las líneas de requisición que cubría vuelven a quedar Por comprar (al borrar sus
     * fuentes, PurchaseOrderRules::unordered() las vuelve a contar como no pedidas). Recalcula los totales.
     *
     * @throws ValidationException si la orden no está en Borrador
     */
    public function removeLine(PurchaseOrderItem $item): void
    {
        $order = $this->orderOf($item);
        $this->ensureEditable($order);

        DB::transaction(function () use ($item, $order): void {
            $item->sources()->delete();
            $item->delete();
            $this->syncTotals($order);
        });
    }

    /**
     * Suma los totales de la orden desde sus líneas, en pesos enteros: subtotal = Σ subtotales, IVA = Σ IVA de las
     * líneas (IVA por unidad × cantidad) y total = Σ totales. Sin líneas, todo queda en 0 (coalesce).
     */
    public function syncTotals(PurchaseOrder $order): void
    {
        $totals = $order->items()->selectRaw('coalesce(sum(subtotal), 0) as subtotal, coalesce(sum(vat_amount), 0) as vat, coalesce(sum(total), 0) as total')->first();

        $order->update([
            'subtotal' => (int) $totals?->getAttribute('subtotal'),
            'vat_total' => (int) $totals?->getAttribute('vat'),
            'total' => (int) $totals?->getAttribute('total'),
        ]);
    }

    /** Orden de la línea, leída de nuevo de la base para validar su estado actual. */
    private function orderOf(PurchaseOrderItem $item): PurchaseOrder
    {
        return PurchaseOrder::query()->findOrFail($item->purchase_order_id);
    }

    /**
     * Solo se modifica una orden en Borrador (PurchaseOrder::isEditable).
     *
     * @throws ValidationException si la orden ya salió de Borrador
     */
    private function ensureEditable(PurchaseOrder $order): void
    {
        if (! $order->isEditable()) {
            throw ValidationException::withMessages(['purchase_order' => 'Solo se modifica una orden en borrador.']);
        }
    }
}
