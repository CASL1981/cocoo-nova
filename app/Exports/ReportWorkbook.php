<?php

declare(strict_types=1);

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Modules\Administrative\App\Exports\ReportSheet;

/**
 * Libro de Excel de un reporte con varias hojas (ej. proveedores: información, contactos y accionistas). Cada hoja
 * es una ReportSheet: título en la primera fila, encabezados resaltados y los datos debajo.
 */
final class ReportWorkbook implements Export, WithMultipleSheets
{
    /** @param  list<ReportSheet>  $sheets */
    public function __construct(private readonly array $sheets) {}

    /** @return list<ReportSheet> */
    public function sheets(): array
    {
        return $this->sheets;
    }
}
