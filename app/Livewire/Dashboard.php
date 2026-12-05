<?php

namespace App\Livewire;

use App\Enums\DrawStatus;
use App\Enums\Permission;
use App\Enums\SaleStatus;
use App\Models\CustomerRequest;
use App\Models\Draw;
use App\Models\Reservation;
use App\Models\Sale;
use App\Services\ReportService;
use App\Services\TicketHoldService;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Owner dashboard (reports.view) or the employee's own dashboard.
 * Employees only ever see their own sales figures.
 */
#[Title('Dashboard')]
class Dashboard extends Component
{
    public function render(ReportService $reports, TicketHoldService $holds)
    {
        $user = auth()->user();
        $holds->releaseExpired();

        if ($user->can(Permission::ViewReports->value)) {
            return view('livewire.dashboard.owner', [
                'today' => $reports->today(),
                'yesterday' => $reports->salesSummary(today()->subDay(), today()->subDay()),
                'stock' => $reports->liveStock(),
                'draws' => $reports->openDraws(),
                'daily' => $reports->dailySales(7),
                'soldUnsold' => $reports->soldVsUnsold(8),
                'unsold' => $reports->recentUnsold(14),
                'checklist' => $this->checklist(),
                'newRequests' => CustomerRequest::query()->open()->count(),
            ]);
        }

        return view('livewire.dashboard.employee', [
            'today' => $reports->today($user),
            'myLines' => $holds->linesFor($user),
            'recent' => Sale::query()
                ->where('sold_by', $user->id)
                ->whereDate('created_at', today())
                ->with(['customer:id,name,phone', 'draw:id,draw_number'])
                ->withCount('items')
                ->latest()->limit(10)->get(),
            'onSale' => Draw::query()->soldHere()
                ->where('status', DrawStatus::OnSale->value)
                ->where('sale_close_at', '>', now())
                ->with('lottery:id,name')
                ->orderBy('sale_close_at')->limit(6)->get(),
            'activeReservations' => Reservation::query()->active()->where('expires_at', '>', now())->count(),
            'newRequests' => CustomerRequest::query()->open()->count(),
            'cancelledToday' => Sale::query()->where('sold_by', $user->id)->whereDate('created_at', today())
                ->where('status', SaleStatus::Cancelled->value)->count(),
        ]);
    }

    /** @return list<array{label: string, done: bool}> */
    private function checklist(): array
    {
        if (! auth()->user()->can(Permission::ManageSettings->value)) {
            return [];
        }

        $items = [
            ['label' => 'Shop address', 'done' => filled(setting('address'))],
            ['label' => 'Agency number', 'done' => filled(setting('agency_number'))],
            ['label' => 'UPI ID for counter QR payments', 'done' => filled(setting('upi_id'))],
        ];

        return collect($items)->contains('done', false) ? $items : [];
    }
}
