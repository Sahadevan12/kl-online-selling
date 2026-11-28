<?php

namespace App\Livewire\Reports;

use App\Enums\Permission;
use App\Services\ReportService;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Sales count and ₹ per staff member for a date range.
 * Used on its own page and embedded in the owner dashboard.
 */
#[Title('Staff performance')]
class StaffPerformance extends Component
{
    #[Locked]
    public bool $embedded = false;

    public string $from = '';

    public string $to = '';

    public function mount(bool $embedded = false): void
    {
        $this->authorize(Permission::ViewReports->value);
        $this->embedded = $embedded;
        $this->from = today()->toDateString();
        $this->to = today()->toDateString();
    }

    public function setRange(string $range): void
    {
        $this->to = today()->toDateString();
        $this->from = match ($range) {
            '7d' => today()->subDays(6)->toDateString(),
            '30d' => today()->subDays(29)->toDateString(),
            'month' => today()->startOfMonth()->toDateString(),
            default => today()->toDateString(),
        };
    }

    public function render(ReportService $reports)
    {
        $this->authorize(Permission::ViewReports->value);

        $from = rescue(fn () => Carbon::parse($this->from), today(), false);
        $to = rescue(fn () => Carbon::parse($this->to), today(), false);
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $rows = $reports->staffPerformance($from, $to);

        return view('livewire.reports.staff-performance', [
            'rows' => $rows,
            'totals' => [
                'sales' => $rows->sum('sales'),
                'tickets' => $rows->sum('tickets'),
                'amount' => number_format($rows->sum(fn ($r) => (float) $r['amount']), 2, '.', ''),
                'cancelled' => $rows->sum('cancelled'),
            ],
            'rangeLabel' => $from->isSameDay($to) ? $from->format('d M Y') : $from->format('d M').' – '.$to->format('d M Y'),
        ]);
    }
}
