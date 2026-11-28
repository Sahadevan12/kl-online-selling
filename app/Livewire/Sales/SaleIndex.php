<?php

namespace App\Livewire\Sales;

use App\Enums\Permission;
use App\Enums\SaleStatus;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * "My sales" (route sales.mine, every seller) and "All sales"
 * (route sales.index, owner). Employees never see other staff's sales.
 */
class SaleIndex extends Component
{
    use WithPagination;

    /** true on the owner's All sales page. */
    #[Locked]
    public bool $all = false;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $seller = '';

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->all = request()->routeIs('sales.index');
        $this->authorize($this->all ? Permission::ViewAllSales->value : Permission::ViewOwnSales->value);

        $this->from = $this->from ?: today()->toDateString();
        $this->to = $this->to ?: today()->toDateString();
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function setRange(string $range): void
    {
        [$this->from, $this->to] = match ($range) {
            'yesterday' => [today()->subDay()->toDateString(), today()->subDay()->toDateString()],
            'week' => [today()->startOfWeek()->toDateString(), today()->toDateString()],
            'month' => [today()->startOfMonth()->toDateString(), today()->toDateString()],
            default => [today()->toDateString(), today()->toDateString()],
        };
        $this->resetPage();
    }

    private function query(): Builder
    {
        $from = rescue(fn () => Carbon::parse($this->from)->startOfDay(), today()->startOfDay(), false);
        $to = rescue(fn () => Carbon::parse($this->to)->endOfDay(), today()->endOfDay(), false);
        $term = trim($this->search);

        return Sale::query()
            ->when(! $this->all, fn (Builder $q) => $q->where('sold_by', auth()->id()))
            ->when($this->all && $this->seller !== '', fn (Builder $q) => $q->where('sold_by', $this->seller))
            ->when($this->status !== '', fn (Builder $q) => $q->where('status', $this->status))
            ->whereBetween('created_at', [$from, $to])
            ->when($term !== '', function (Builder $q) use ($term) {
                $digits = preg_replace('/\D/', '', $term);
                $q->where(function (Builder $w) use ($term, $digits) {
                    $w->where('invoice_no', 'like', "%{$term}%")
                        ->orWhereHas('customer', fn (Builder $c) => $c->where('name', 'like', "%{$term}%")
                            ->when($digits !== '', fn ($cc) => $cc->orWhere('phone', 'like', "%{$digits}%")));
                    if (strlen($digits) === 6) {
                        $w->orWhereHas('items', fn (Builder $i) => $i->where('number', $digits));
                    }
                });
            });
    }

    public function render()
    {
        $base = $this->query();

        $totals = (clone $base)->where('status', SaleStatus::Completed->value)
            ->selectRaw('COUNT(*) as sales, COALESCE(SUM(total_amount), 0) as amount')
            ->toBase()->first();

        $tickets = SaleItem::query()
            ->whereIn('sale_id', (clone $base)->where('status', SaleStatus::Completed->value)->select('id'))
            ->count();

        return view('livewire.sales.sale-index', [
            'sales' => $base->with(['customer:id,name,phone', 'draw:id,lottery_id,draw_number', 'draw.lottery:id,name', 'seller:id,name'])
                ->withCount('items')
                ->latest()
                ->paginate(25),
            'totals' => $totals,
            'ticketTotal' => $tickets,
            'sellers' => $this->all ? User::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'statuses' => SaleStatus::cases(),
        ])->title($this->all ? 'All sales' : 'My sales');
    }
}
