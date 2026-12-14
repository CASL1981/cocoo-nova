<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Exports;

use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Hoja de reporte (consolidado de requisiciones, orden de compra): título en la primera fila, encabezados resaltados en la
 * segunda y los datos debajo. Columnas con ancho automático.
 */
final class ReportSheet implements FromArray, ShouldAutoSize, WithEvents, WithTitle
{
    /** Color de fondo (RGB, azul del tema) de la fila de encabezados; el texto va en blanco y negrita. */
    private const HEADER_FILL = '227ACB';

    /**
     * @param  string  $title  Nombre de la pestaña (se depura en title()).
     * @param  string  $subtitle  Texto de la primera fila (ej. período y categoría).
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows
     */
    public function __construct(
        private readonly string $title,
        private readonly string $subtitle,
        private readonly array $headings,
        private readonly array $rows,
    ) {}

    /**
     * Contenido de la hoja: fila 1 = subtítulo, fila 2 = encabezados, desde la fila 3 los datos.
     *
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        return [[$this->subtitle], $this->headings, ...array_map(fn (array $row): array => array_map(self::cell(...), $row), $this->rows)];
    }

    /**
     * Valor que PhpSpreadsheet sabe escribir. Un enum o una fecha sin convertir hacían fallar la descarga con
     * "Unable to bind unstringable object" (reporte de proveedores, 2026-12-14): los enums salen con su etiqueta y las
     * fechas como AAAA-MM-DD.
     */
    private static function cell(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => method_exists($value, 'label') ? $value->label() : $value->value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            default => $value,
        };
    }

    /**
     * Excel limita el nombre de la hoja a 31 caracteres y no admite : \ / ? * [ ]: esos caracteres se cambian por
     * espacio y el nombre se corta a 31 caracteres sin puntos suspensivos.
     */
    public function title(): string
    {
        return self::sheetName($this->title);
    }

    /** Nombre válido de pestaña de Excel (ver title()); lo usan los libros que deben evitar nombres repetidos. */
    public static function sheetName(string $title): string
    {
        return Str::limit(str_replace([':', '\\', '/', '?', '*', '[', ']'], ' ', $title), 31, '');
    }

    /**
     * Nombre de pestaña que no repite ninguno de `$used` (Excel no distingue mayúsculas y falla con nombres repetidos).
     * Si ya existe, se corta y se agrega un sufijo: "DISTRIBUIDORA DE PAPELES DEL CA (2)". Registra el nombre en `$used`.
     *
     * @param  array<string, true>  $used  nombres ya usados, en mayúscula
     */
    public static function uniqueSheetName(string $title, array &$used): string
    {
        $name = self::sheetName($title);
        $suffix = 1;

        while (isset($used[mb_strtoupper($name)])) {
            $suffix++;
            $tail = " ({$suffix})";
            $name = rtrim(mb_substr(self::sheetName($title), 0, 31 - mb_strlen($tail))).$tail;
        }

        $used[mb_strtoupper($name)] = true;

        return $name;
    }

    /**
     * Formato al terminar la hoja: subtítulo (A1) en negrita tamaño 12 y encabezados (fila 2, de la columna A hasta la
     * última con encabezado, mínimo A) en negrita blanca sobre HEADER_FILL.
     *
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $last = Coordinate::stringFromColumnIndex(max(1, count($this->headings)));

                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
                $header = $sheet->getStyle("A2:{$last}2");
                $header->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
                $header->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::HEADER_FILL);
            },
        ];
    }
}
