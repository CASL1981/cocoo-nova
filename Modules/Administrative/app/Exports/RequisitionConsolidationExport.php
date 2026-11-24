<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Libro del consolidado de requisiciones (paso 9): hoja CONSOLIDADO (artículo × C.U., inventario y compra) y una
 * hoja por proveedor con lo que hay que comprar, base de las órdenes de compra (paso 10).
 *
 * Excepción a "nunca una clase Export por modelo": es un reporte con varias hojas que GenericExport no cubre.
 */
final class RequisitionConsolidationExport implements Export, WithMultipleSheets
{
    /**
     * @param  array{servicePoints: array<int, string>, rows: list<array{code: string, name: string, unit: string, provider: string|null,
     *     quantities: array<int, int>, total: int, stock: int|null, from_stock: int, to_purchase: int, unit_price: float|null,
     *     vat_rate: float|null, unit_vat: int|null, purchase_subtotal: int|null, purchase_vat: int|null, purchase_value: int|null,
     *     status: string, status_class: string, status_detail: string|null}>}  $report
     */
    public function __construct(private readonly array $report, private readonly string $subtitle) {}

    /** @return list<ReportSheet> */
    public function sheets(): array
    {
        $points = $this->report['servicePoints'];
        $headings = ['Código', 'Artículo', 'Unidad', ...array_values($points), 'Total aprobado', 'Saldo kardex', 'De inventario',
            'A comprar', 'Proveedor', 'Precio unitario (antes de IVA)', 'IVA %', 'IVA unitario', 'Subtotal', 'IVA', 'Valor a comprar (con IVA)', 'Estado', 'Detalle del estado'];

        $rows = array_map(fn (array $row) => [
            $row['code'], $row['name'], $row['unit'], ...array_values($row['quantities']), $row['total'], $row['stock'],
            $row['from_stock'], $row['to_purchase'], $row['provider'], $row['unit_price'], $row['vat_rate'], $row['unit_vat'],
            $row['purchase_subtotal'], $row['purchase_vat'], $row['purchase_value'], $row['status'], $row['status_detail'],
        ], $this->report['rows']);

        $sheets = [new ReportSheet('CONSOLIDADO', $this->subtitle, $headings, $rows)];

        /** Lo que hay que comprar, agrupado por proveedor del artículo. */
        $byProvider = [];

        foreach ($this->report['rows'] as $row) {
            if ($row['to_purchase'] > 0) {
                $byProvider[(string) ($row['provider'] ?? 'SIN PROVEEDOR')][] = [$row['code'], $row['name'], $row['unit'], $row['to_purchase'],
                    $row['unit_price'], $row['vat_rate'], $row['unit_vat'], $row['purchase_subtotal'], $row['purchase_vat'], $row['purchase_value']];
            }
        }

        foreach ($byProvider as $provider => $rows) {
            $sheets[] = new ReportSheet((string) $provider, $this->subtitle,
                ['Código', 'Artículo', 'Unidad', 'Cantidad a comprar', 'Precio unitario (antes de IVA)', 'IVA %', 'IVA unitario', 'Subtotal', 'IVA', 'Valor (con IVA)'], $rows);
        }

        return $sheets;
    }
}
