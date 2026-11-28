<?php

namespace App\Livewire\Reports;

use App\Enums\Permission;
use App\Models\Lottery;
use App\Services\ReportService;
use App\Support\ReportFilters;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Unsold tickets grouped by draw and series, with ₹ value.
 * Tickets become UNSOLD automatically when a draw's sale closes
 * (luckydesk:close-due-draws, every minute) or when the owner closes it.
 */
#[Title('Unsold stock')]
class UnsoldReport extends Component
{
    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url(as: 'lottery', except: '')]
    public string $lotteryId = '';

    public function mount(): void
    {
        $this->authorize(Permission::ViewReports->value);

        $filters = ReportFilters::forUnsold($this->from ?: null, $this->to ?: null);
        $this->from = $filters->from->toDateString();
        $this->to = $filters->to->toDateString();
    }

    public function render(ReportService $reports)
    {
        $filters = ReportFilters::forUnsold($this->from, $this->to, $this->lotteryId);
        $groups = $reports->unsoldByDraw($filters->from, $filters->to, $filters->lotteryId);

        return view('livewire.reports.unsold-report', [
            'filters' => $filters,
            'groups' => $groups,
            'totalCount' => $groups->sum('count'),
            'totalValue' => $groups->reduce(fn (string $sum, array $g) => bcadd($sum, $g['value'], 2), '0.00'),
            'lotteries' => Lottery::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
