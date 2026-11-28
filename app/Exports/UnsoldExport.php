<?php

namespace App\Exports;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Support\ReportFilters;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Two sheets: "Summary" (draw × series with ₹ value) and "Tickets"
 * (every unsold ticket number, kept as text so leading zeros survive).
 */
class UnsoldExport implements WithMultipleSheets
{
    /**
     * @param  Collection<int, array{draw: \App\Models\Draw, series: array<string, int>, count: int, value: string}>  $groups
     */
    public function __construct(
        private readonly Collection $groups,
        private readonly ReportFilters $filters,
    ) {}

    public function sheets(): array
    {
        return [
            new class($this->groups, $this->filters) implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithStyles, WithTitle
            {
                public function __construct(private Collection $groups, private ReportFilters $filters) {}

                public function title(): string
                {
                    return 'Summary';
                }

                public function headings(): array
                {
                    return [
                        ['Unsold stock · '.setting('shop_name').' · draws '.$this->filters->label()],
                        ['Lottery', 'Draw', 'Draw date', 'Series', 'Unsold tickets', 'Face price', 'Value'],
                    ];
                }

                public function array(): array
                {
                    $rows = [];
                    $count = 0;
                    $value = '0.00';

                    foreach ($this->groups as $g) {
                        $draw = $g['draw'];
                        foreach ($g['series'] as $series => $n) {
                            $rows[] = [
                                $draw->lottery->name,
                                $draw->draw_number,
                                $draw->draw_date->format('d-m-Y'),
                                $series,
                                $n,
                                (float) $draw->face_price,
                                (float) bcmul((string) $draw->face_price, (string) $n, 2),
                            ];
                        }
                        $rows[] = ['', $draw->draw_number.' total', '', '', $g['count'], '', (float) $g['value']];
                        $count += $g['count'];
                        $value = bcadd($value, $g['value'], 2);
                    }

                    $rows[] = ['', 'GRAND TOTAL', '', '', $count, '', (float) $value];

                    return $rows;
                }

                public function columnFormats(): array
                {
                    return ['F' => '"₹"#,##0.00', 'G' => '"₹"#,##0.00'];
                }

                public function styles(Worksheet $sheet): array
                {
                    return [1 => ['font' => ['bold' => true, 'size' => 13]], 2 => ['font' => ['bold' => true]]];
                }
            },

            // String binder: every cell is text, so 012345 keeps its leading zero.
            new class($this->groups->map(fn ($g) => $g['draw']->id)->all()) extends StringValueBinder implements FromQuery, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping, WithTitle
            {
                public function __construct(private array $drawIds) {}

                public function title(): string
                {
                    return 'Tickets';
                }

                public function query()
                {
                    return Ticket::query()
                        ->with('draw:id,draw_number,lottery_id', 'draw.lottery:id,name')
                        ->whereIn('draw_id', $this->drawIds ?: [0])
                        ->where('status', TicketStatus::Unsold->value)
                        ->orderBy('draw_id')->orderBy('series')->orderBy('number');
                }

                public function headings(): array
                {
                    return ['Lottery', 'Draw', 'Series', 'Number'];
                }

                public function map($ticket): array
                {
                    return [$ticket->draw->lottery->name, $ticket->draw->draw_number, $ticket->series, $ticket->number];
                }
            },
        ];
    }
}
