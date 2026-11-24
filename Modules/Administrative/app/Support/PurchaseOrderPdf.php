<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Support;

use App\Settings\CompanySettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Models\PurchaseOrderItem;

/**
 * PDF de la orden de compra, copia del formato físico FO-400-28 versión 10 (doc/FO-400-28 Orden de Compra V10.xls):
 * encabezado con los datos de la empresa, líneas agrupadas por C.U. con su subtotal (una factura por C.U.), una línea
 * de IVA por tarifa (decisión del 2026-11-20), condiciones, sitio y tiempo de entrega y los recuadros Revisado /
 * Aprobado / Aceptado (hoy se firman a mano). Marca "BORRADOR" mientras no esté aprobada.
 */
final class PurchaseOrderPdf
{
    /** Datos del formato físico vigente: una versión nueva del formato se actualiza aquí. */
    public const FORM = ['code' => 'FO-400-28', 'version' => '10', 'issued_on' => '23/09/2021'];

    public const RELATIONS = ['items.servicePoint:id,code,name,abbreviation', 'reviewer:id,name,lastname', 'approver:id,name,lastname'];

    public static function render(PurchaseOrder $order): string
    {
        $company = app(CompanySettings::class);
        $order->loadMissing(self::RELATIONS);

        $pdf = Pdf::loadView('administrative::pdf.purchase-order', [
            'order' => $order,
            'company' => $company,
            'logo' => self::logo($company),
            'form' => self::FORM,
            'groups' => self::groups($order),
            'vatByRate' => self::vatByRate($order),
            'draft' => in_array($order->status->value, ['draft', 'reviewed'], true),
        ])->setPaper('letter');

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 98, 43, 'Página: {PAGE_NUM} de {PAGE_COUNT}', $font, 6.4, [0, 0, 0]);

        return $dompdf->output();
    }

    public static function fileName(PurchaseOrder $order): string
    {
        return 'orden-compra-'.str($order->displayNumber())->slug().'.pdf';
    }

    /**
     * Líneas agrupadas por C.U. con su subtotal.
     *
     * @return Collection<int, array{label: string, items: Collection<int, PurchaseOrderItem>, subtotal: int}>
     */
    public static function groups(PurchaseOrder $order): Collection
    {
        $groups = [];

        foreach ($order->items->sortBy(fn (PurchaseOrderItem $item) => [$item->servicePoint?->code, $item->description]) as $item) {
            $key = (string) ($item->service_point_id ?? 0);
            $groups[$key] ??= ['label' => $item->servicePoint->code ?? '—', 'items' => [], 'subtotal' => 0];
            $groups[$key]['items'][] = $item;
            $groups[$key]['subtotal'] += $item->subtotal;
        }

        return collect(array_values(array_map(
            fn (array $group) => ['label' => $group['label'], 'items' => collect($group['items']), 'subtotal' => $group['subtotal']],
            $groups,
        )));
    }

    /**
     * IVA total por tarifa (una línea por tarifa con IVA).
     *
     * @return array<string, int>
     */
    public static function vatByRate(PurchaseOrder $order): array
    {
        return $order->items->filter(fn (PurchaseOrderItem $item) => $item->vat_amount > 0)
            ->groupBy(fn (PurchaseOrderItem $item) => rtrim(rtrim(number_format((float) $item->vat_rate, 2, '.', ''), '0'), '.'))
            ->map(fn (Collection $items) => (int) $items->sum('vat_amount'))->sortKeys()->all();
    }

    /** Logo de Datos de la empresa embebido (DomPDF no descarga imágenes por URL), o null. */
    private static function logo(CompanySettings $company): ?string
    {
        $disk = Storage::disk('public');

        if ($company->logo_path === null || ! $disk->exists($company->logo_path)) {
            return null;
        }

        return 'data:'.$disk->mimeType($company->logo_path).';base64,'.base64_encode((string) $disk->get($company->logo_path));
    }
}
