<?php

namespace App\Livewire\Stock;

use App\Enums\DrawStatus;
use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Draw;
use App\Models\Ticket;
use App\Services\StockAdjustmentService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Stock view for one draw: per-series counts and a searchable ticket list.
 * Owners also get bulk actions (damaged / restore / remove).
 */
#[Title('Stock')]
class StockIndex extends Component
{
    use WithPagination;

    public const PER_PAGE = 60;

    #[Url(as: 'draw')]
    public ?int $drawId = null;

    #[Url(except: '')]
    public string $search = '';

    /** ends | contains (a full 6-digit number always matches exactly) */
    #[Url(except: 'ends')]
    public string $match = 'ends';

    #[Url(except: '')]
    public string $series = '';

    #[Url(except: '')]
    public string $status = '';

    /** @var list<int> */
    public array $selected = [];

    public bool $showDamage = false;

    public string $damageReason = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Ticket::class);

        if (! $this->drawId || ! Draw::whereKey($this->drawId)->exists()) {
            $this->drawId = Draw::query()->soldHere()->open()->orderBy('draw_date')->value('id')
                ?? Draw::query()->soldHere()->latest('draw_date')->value('id');
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['drawId', 'search', 'match', 'series', 'status'], true)) {
            $this->resetPage();
            $this->selected = [];
        }

        if ($property === 'drawId') {
            $this->series = '';
            unset($this->draw);
        }
    }

    #[Computed]
    public function draw(): ?Draw
    {
        return $this->drawId ? Draw::with('lottery')->withStockCounts()->find($this->drawId) : null;
    }

    #[Computed]
    public function canManage(): bool
    {
        return $this->draw !== null && auth()->user()->can('manageStock', $this->draw);
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'match', 'series', 'status']);
        $this->resetPage();
    }

    public function selectPage(): void
    {
        $this->selected = $this->ticketQuery()
            ->forPage($this->getPage(), self::PER_PAGE)
            ->pluck('id')->all();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function openDamage(): void
    {
        $this->authorizeManage();
        $this->damageReason = '';
        $this->resetValidation();
        $this->showDamage = true;
    }

    public function markDamaged(StockAdjustmentService $service): void
    {
        $this->authorizeManage();
        $this->validate(['damageReason' => ['required', 'string', 'min:3', 'max:191']], ['damageReason.required' => 'Say what happened (torn, missing, wet...).']);

        $this->run(fn () => $service->markDamaged($this->draw, $this->selectedIds(), $this->damageReason, auth()->user()), 'marked damaged / missing');
        $this->showDamage = false;
    }

    public function restore(StockAdjustmentService $service): void
    {
        $this->authorizeManage();
        $this->run(fn () => $service->restore($this->draw, $this->selectedIds(), auth()->user()), 'restored to available');
    }

    public function remove(StockAdjustmentService $service): void
    {
        $this->authorizeManage();
        $this->run(fn () => $service->remove($this->draw, $this->selectedIds(), auth()->user()), 'removed from stock');
    }

    /** Delete one ticket entered by mistake (only if it was never sold). */
    public function removeTicket(int $ticketId, StockAdjustmentService $service): void
    {
        $this->authorizeManage();
        $this->run(fn () => $service->remove($this->draw, [$ticketId], auth()->user()), 'removed from stock');
    }

    /** Delete a whole set: every unsold ticket of this number in the draw. */
    public function removeSet(string $number, StockAdjustmentService $service): void
    {
        $this->authorizeManage();
        $ids = Ticket::query()->where('draw_id', $this->draw->id)->where('number', $number)->pluck('id')->all();
        $this->run(fn () => $service->remove($this->draw, $ids, auth()->user()), "of {$number} removed from stock");
    }

    private function run(callable $action, string $verb): void
    {
        try {
            $count = $action();
            $this->dispatch('notify', message: "{$count} ticket(s) {$verb}.");
            $this->selected = [];
            unset($this->draw);
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', message: $e->getMessage(), type: 'error');
        }
    }

    private function authorizeManage(): void
    {
        abort_unless($this->draw, 404);
        $this->authorize('manageStock', $this->draw);
    }

    /** @return list<int> */
    private function selectedIds(): array
    {
        return array_values(array_map('intval', $this->selected));
    }

    private function ticketQuery(): Builder
    {
        $digits = preg_replace('/\D/', '', $this->search);

        return Ticket::query()
            ->where('draw_id', $this->drawId)
            ->when($this->series !== '', fn (Builder $q) => $q->where('series', $this->series))
            ->when($this->status !== '', fn (Builder $q) => $q->where('status', $this->status))
            ->when($digits !== '', function (Builder $q) use ($digits) {
                if (strlen($digits) >= 6) {
                    $q->where('number', substr($digits, 0, 6));
                } elseif ($this->match === 'contains') {
                    $q->where('number', 'like', "%{$digits}%");
                } else {
                    $q->where('number', 'like', "%{$digits}");
                }
            })
            ->orderBy('number')
            ->orderBy('series');
    }

    public function render()
    {
        $draw = $this->draw;

        $matrix = [];
        if ($draw) {
            Ticket::query()
                ->where('draw_id', $draw->id)
                ->selectRaw('series, status, COUNT(*) as total')
                ->groupBy('series', 'status')
                ->get()
                ->each(function ($row) use (&$matrix) {
                    $matrix[$row->series][$row->status->value] = (int) $row->total;
                });
        }

        $drawOptions = Draw::query()->soldHere()
            ->with('lottery:id,name,code')
            ->where(fn (Builder $q) => $q->open()->orWhere('draw_date', '>=', now()->subDays(45)))
            ->orderByRaw("FIELD(status, '".DrawStatus::OnSale->value."', '".DrawStatus::Draft->value."', '".DrawStatus::Closed->value."', '".DrawStatus::Resulted->value."')")
            ->orderBy('draw_date')
            ->get();

        return view('livewire.stock.stock-index', [
            'withoutPhoto' => $draw ? Ticket::query()->where('draw_id', $draw->id)->where('status', TicketStatus::Available->value)->whereNull('photo_id')->count() : 0,
            'drawOptions' => $drawOptions,
            'tickets' => $draw ? $this->ticketQuery()->with('holder:id,name')->paginate(self::PER_PAGE) : null,
            'matrix' => $matrix,
            'statuses' => TicketStatus::cases(),
        ]);
    }
}
