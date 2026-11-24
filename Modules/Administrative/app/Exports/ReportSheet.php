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
 * segunda y los datos debajo.
 */
final class ReportSheet implements FromArray, ShouldAutoSize, WithEvents, WithTitle
{
    private const HEADER_FILL = '227ACB';

    /**
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows
     */
    public function __construct(
        private readonly string $title,
        private readonly string $subtitle,
        private readonly array $headings,
        private readonly array $rows,
    ) {}

    /** @return list<list<mixed>> */
    public function array(): array
    {
        return [[$this->subtitle], $this->headings, ...$this->rows];
    }

    /** Excel limita el nombre de la hoja a 31 caracteres y no admite : \ / ? * [ ]. */
    public function title(): string
    {
        return Str::limit(str_replace([':', '\\', '/', '?', '*', '[', ']'], ' ', $this->title), 31, '');
    }

    /** @return array<class-string, callable> */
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
