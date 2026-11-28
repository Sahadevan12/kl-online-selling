<?php

namespace App\Exports;

use App\Models\Draw;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Downloadable template for stock import. Every cell is written as text so
 * Excel keeps leading zeros (e.g. 012345).
 */
class StockTemplateExport extends StringValueBinder implements FromArray, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithHeadings
{
    public function __construct(private readonly ?Draw $draw = null) {}

    public function headings(): array
    {
        return ['series', 'number'];
    }

    public function array(): array
    {
        $series = $this->draw?->series() ?: ['WA', 'WB'];

        return [
            [$series[0], '012345'],
            [$series[0], '012346'],
            [$series[1] ?? $series[0], '012345'],
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_TEXT,
            'B' => NumberFormat::FORMAT_TEXT,
        ];
    }
}
