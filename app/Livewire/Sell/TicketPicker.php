<?php

namespace App\Livewire\Sell;

use App\Enums\DrawStatus;
use App\Enums\Permission;
use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Draw;
use App\Models\Lottery;
use App\Models\SetType;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketHoldService;
use App\Support\TicketCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The counter's main screen: pick tickets like seats on a bus.
 * Green = available, yellow = held by another counter, blue = mine,
 * grey = sold. Picking a card holds it; picking it again releases it.
 */
#[Title('Sell tickets')]
class TicketPicker extends Component
{
    public const PAGE = 120;

    #[Url(as: 'lottery')]
    public ?int $lotteryId = null;

    #[Url(as: 'draw')]
    public ?int $drawId = null;

    #[Url(as: 'type')]
    public ?int $setTypeId = null;

    #[Url(except: '')]
    public string $search = '';

    /** ends | contains. A full 6-digit number always matches exactly. */
    #[Url(except: 'ends')]
    public string $match = 'ends';

    /** Single view only. */
    #[Url(except: '')]
    public string $series = '';

    /** Set view: show only numbers where the whole set can be picked. */
    public bool $completeOnly = false;

    public bool $hideSold = false;

    public int $limit = self::PAGE;

    public function mount(): void
    {
        $this->authorize(Permission::SellTickets->value);

        // Coming back with tickets already selected? Reopen that draw.
        $heldDrawId = Ticket::query()->counterHold()->where('held_by', auth()->id())->whereNotNull('hold_group')->value('draw_id');
        if ($heldDrawId) {
            $this->drawId = $heldDrawId;
            $this->lotteryId = Draw::whereKey($heldDrawId)->value('lottery_id');
        }

        $this->normaliseSelection();
    }

    // ---------------------------------------------------------------
    // Selection of lottery / draw / set type
    // ---------------------------------------------------------------

    public function updatedLotteryId(): void
    {
        $this->drawId = null;
        $this->setTypeId = null;
        $this->resetFilters();
        $this->normaliseSelection();
    }

    public function updatedDrawId(): void
    {
        $this->resetFilters();
        $this->normaliseSelection();
    }

    public function updatedSetTypeId(): void
    {
        $this->series = '';
        $this->limit = self::PAGE;
        $this->normaliseSelection();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'match', 'series', 'completeOnly', 'hideSold'], true)) {
            $this->limit = self::PAGE;
        }
    }

    public function selectDraw(int $drawId): void
    {
        $this->drawId = $drawId;
        $this->updatedDrawId();
    }

    public function selectSetType(int $setTypeId): void
    {
        $this->setTypeId = $setTypeId;
        $this->updatedSetTypeId();
    }

    public function loadMore(): void
    {
        $this->limit = min($this->limit + self::PAGE, 3000);
    }

    private function resetFilters(): void
    {
        $this->reset(['search', 'match', 'series', 'completeOnly', 'hideSold']);
        $this->limit = self::PAGE;
    }

    /** Make sure lottery, draw and set type point at something sellable. */
    private function normaliseSelection(): void
    {
        unset($this->lotteries, $this->draws, $this->draw, $this->setTypes, $this->setType);

        if (! $this->lotteries->contains('id', $this->lotteryId)) {
            $this->lotteryId = $this->lotteries->first()?->id;
            unset($this->draws);
        }

        if (! $this->draws->contains('id', $this->drawId)) {
            $this->drawId = $this->draws->first()?->id;
        }
        unset($this->draw, $this->setTypes, $this->setType);

        if (! $this->setTypes->contains('id', $this->setTypeId)) {
            $this->setTypeId = $this->setTypes->first()?->id;
        }
        unset($this->setType);
    }

    // ---------------------------------------------------------------
    // Computed data
    // ---------------------------------------------------------------

    /** Active lotteries that have a draw on sale, soonest sale close first. */
    #[Computed]
    public function lotteries(): Collection
    {
        $onSale = fn (Builder $q) => $q->where('status', DrawStatus::OnSale->value)->where('sale_close_at', '>', now());

        return Lottery::query()->active()->soldHere()
            ->whereHas('draws', $onSale)
            ->withMin(['draws as next_close_at' => $onSale], 'sale_close_at')
            ->orderBy('next_close_at')->orderBy('name')
            ->get(['id', 'name', 'code', 'category']);
    }

    #[Computed]
    public function draws(): Collection
    {
        if (! $this->lotteryId) {
            return collect();
        }

        return Draw::query()
            ->where('lottery_id', $this->lotteryId)
            ->where('status', DrawStatus::OnSale->value)
            ->where('sale_close_at', '>', now())
            ->orderBy('draw_date')
            ->get(['id', 'lottery_id', 'draw_number', 'draw_date', 'sale_close_at', 'face_price', 'status']);
    }

    #[Computed]
    public function draw(): ?Draw
    {
        return $this->drawId ? Draw::with('lottery.setSeries')->find($this->drawId) : null;
    }

    /** Set types for this lottery's category that actually fit its series. */
    #[Computed]
    public function setTypes(): Collection
    {
        $draw = $this->draw;
        if (! $draw) {
            return collect();
        }

        return SetType::query()->active()->ordered()->forCategory($draw->lottery->category)->get()
            ->filter(fn (SetType $t) => $t->isSingle() || count($t->seriesFor($draw->lottery)) > 1)
            ->values();
    }

    #[Computed]
    public function setType(): ?SetType
    {
        return $this->setTypes->firstWhere('id', $this->setTypeId);
    }

    /** @return list<string> series a set of the current type covers */
    #[Computed]
    public function setSeries(): array
    {
        return $this->setType && ! $this->setType->isSingle() ? $this->setType->seriesFor($this->draw->lottery) : [];
    }

    // ---------------------------------------------------------------
    // Actions
    // ---------------------------------------------------------------

    public function toggleTicket(int $ticketId, TicketHoldService $holds): void
    {
        $this->authorize(Permission::SellTickets->value);
        $draw = $this->draw;
        $ticket = Ticket::query()->where('draw_id', $draw?->id)->find($ticketId);

        if (! $draw || ! $ticket) {
            $this->notifyError('That ticket is no longer in stock.');

            return;
        }

        if ($ticket->isHeldBy(auth()->user())) {
            $holds->release(auth()->user(), $ticket->hold_group);

            return;
        }

        $this->attempt(fn () => $holds->holdSingle(auth()->user(), $draw, $ticket, $this->setType));
    }

    public function toggleSet(string $number, TicketHoldService $holds): void
    {
        $this->authorize(Permission::SellTickets->value);
        $draw = $this->draw;
        $series = $this->setSeries;

        if (! $draw || ! $series) {
            return;
        }

        $mine = Ticket::query()->counterHold()
            ->where('draw_id', $draw->id)->where('number', $number)->whereIn('series', $series)
            ->where('held_by', auth()->id())
            ->get(['id', 'hold_group']);

        if ($mine->isNotEmpty()) {
            $groups = $mine->pluck('hold_group')->unique();
            if ($groups->count() === 1 && $mine->count() === count($series)) {
                $holds->release(auth()->user(), $groups->first());
            } else {
                $this->notifyError("Some series of {$number} are already in your selection as separate tickets. Remove those first.");
            }

            return;
        }

        $this->attempt(fn () => $holds->holdSet(auth()->user(), $draw, $this->setType, $number));
    }

    /**
     * Barcode gun (or typed "WA 123456"): pick the scanned ticket, or its
     * whole set when a set type is chosen.
     */
    public function scan(string $code, TicketHoldService $holds): void
    {
        $this->authorize(Permission::SellTickets->value);
        $draw = $this->draw;
        $parsed = $draw ? TicketCode::parse($code, $draw->series()) : null;

        if (! $parsed) {
            $this->notifyError($draw ? "Couldn't read a ticket from \"".mb_substr(trim($code), 0, 40).'". Scan again or type it like WA 123456.' : 'Choose a draw first.');

            return;
        }

        if ($this->setSeries) {
            if (! in_array($parsed['series'], $this->setSeries, true)) {
                $this->notifyError("{$parsed['series']} {$parsed['number']} is not part of a {$this->setType->name}.");

                return;
            }
            $this->toggleSet($parsed['number'], $holds);

            return;
        }

        $ticket = Ticket::query()->where('draw_id', $draw->id)->where('series', $parsed['series'])->where('number', $parsed['number'])->first();
        if (! $ticket) {
            $this->notifyError("{$parsed['series']} {$parsed['number']} is not in stock for this draw.");

            return;
        }

        $this->toggleTicket($ticket->id, $holds);
    }

    public function releaseLine(string $group, TicketHoldService $holds): void
    {
        $holds->release(auth()->user(), $group);
    }

    public function clearSelection(TicketHoldService $holds): void
    {
        $count = $holds->releaseAll(auth()->user());
        $this->dispatch('notify', message: "Released {$count} ticket(s).");
    }

    public function proceed(TicketHoldService $holds)
    {
        if ($holds->linesFor(auth()->user())->isEmpty()) {
            $this->notifyError('Pick at least one ticket first.');

            return null;
        }

        return $this->redirectRoute('sell.checkout', navigate: true);
    }

    private function attempt(callable $hold): void
    {
        try {
            $hold();
        } catch (BusinessRuleException $e) {
            $this->notifyError($e->getMessage());
        }
    }

    private function notifyError(string $message): void
    {
        $this->dispatch('notify', message: $message, type: 'error');
    }

    // ---------------------------------------------------------------
    // Grid queries
    // ---------------------------------------------------------------

    private function applyNumberSearch(Builder $query): void
    {
        $digits = preg_replace('/\D/', '', $this->search);

        if ($digits === '') {
            return;
        }

        if (strlen($digits) >= 6) {
            $query->where('number', substr($digits, 0, 6));
        } elseif ($this->match === 'contains') {
            $query->where('number', 'like', "%{$digits}%");
        } else {
            $query->where('number', 'like', "%{$digits}");
        }
    }

    /**
     * @return array{cards: list<array<string, mixed>>, total: int}
     */
    private function singleCards(Draw $draw, User $user): array
    {
        $query = Ticket::query()
            ->where('draw_id', $draw->id)
            ->whereIn('status', [TicketStatus::Available->value, TicketStatus::Held->value, TicketStatus::Sold->value])
            ->when($this->series !== '', fn (Builder $q) => $q->where('series', $this->series))
            ->when($this->hideSold, fn (Builder $q) => $q->where('status', '!=', TicketStatus::Sold->value));
        $this->applyNumberSearch($query);

        $total = (clone $query)->count();
        $tickets = $query->orderBy('number')->orderBy('series')->limit($this->limit)
            ->get(['id', 'series', 'number', 'status', 'held_by', 'hold_expires_at', 'reservation_id', 'customer_request_id']);

        $holders = User::query()->whereIn('id', $tickets->pluck('held_by')->filter()->unique())->pluck('name', 'id');

        $cards = $tickets->map(function (Ticket $t) use ($user, $holders) {
            $state = match (true) {
                $t->status === TicketStatus::Sold => 'sold',
                $t->isHeldBy($user) => 'mine',
                $t->isSellableNow() => 'available',
                default => 'held',
            };

            return [
                'id' => $t->id,
                'series' => $t->series,
                'number' => $t->number,
                'state' => $state,
                'holder' => $state === 'held' ? ($t->reservation_id ? 'Reserved' : ($t->customer_request_id ? 'Customer booking' : ($holders[$t->held_by] ?? 'another counter'))) : null,
            ];
        })->all();

        return ['cards' => $cards, 'total' => $total];
    }

    /**
     * One card per number with how many of the set's series are free.
     *
     * @return array{cards: list<array<string, mixed>>, total: int}
     */
    private function setCards(Draw $draw, User $user, array $series): array
    {
        $now = now()->toDateTimeString();
        $size = count($series);

        $query = Ticket::query()
            ->where('draw_id', $draw->id)
            ->whereIn('series', $series)
            ->whereIn('status', [TicketStatus::Available->value, TicketStatus::Held->value, TicketStatus::Sold->value]);
        $this->applyNumberSearch($query);

        $query->selectRaw(
            "number,
             SUM(CASE WHEN status = 'available' OR (status = 'held' AND hold_expires_at <= ?) THEN 1 ELSE 0 END) AS free_count,
             SUM(CASE WHEN status = 'held' AND hold_expires_at > ? AND held_by = ? AND reservation_id IS NULL THEN 1 ELSE 0 END) AS mine_count,
             SUM(CASE WHEN status = 'held' AND hold_expires_at > ? AND (held_by <> ? OR reservation_id IS NOT NULL) THEN 1 ELSE 0 END) AS held_count,
             SUM(CASE WHEN status = 'sold' THEN 1 ELSE 0 END) AS sold_count",
            [$now, $now, $user->id, $now, $user->id]
        )->groupBy('number');

        if ($this->completeOnly) {
            $query->havingRaw('(free_count = ? OR mine_count = ?)', [$size, $size]);
        }
        if ($this->hideSold) {
            $query->havingRaw('sold_count = 0');
        }

        $total = DB::query()->fromSub((clone $query)->toBase(), 'sets')->count();
        $rows = $query->orderBy('number')->limit($this->limit)->toBase()->get();

        $cards = $rows->map(function ($row) use ($size) {
            $free = (int) $row->free_count;
            $mine = (int) $row->mine_count;
            $sold = (int) $row->sold_count;

            $state = match (true) {
                $mine === $size => 'mine',
                $free === $size => 'available',
                $sold === $size => 'sold',
                (int) $row->held_count > 0 && $free + (int) $row->held_count === $size => 'held',
                default => 'partial',
            };

            return [
                'number' => $row->number,
                'state' => $state,
                'free' => $free,
                'size' => $size,
            ];
        })->all();

        return ['cards' => $cards, 'total' => $total];
    }

    public function render(TicketHoldService $holds)
    {
        $user = auth()->user();
        $draw = $this->draw;

        if ($draw) {
            $holds->releaseExpired($draw); // lazy expiry on every refresh
        }

        $grid = ['cards' => [], 'total' => 0];
        if ($draw && $this->setType) {
            $grid = $this->setType->isSingle()
                ? $this->singleCards($draw, $user)
                : $this->setCards($draw, $user, $this->setSeries);
        }

        $lines = $holds->linesFor($user);

        return view('livewire.sell.ticket-picker', [
            'grid' => $grid,
            'lines' => $lines,
            'total' => TicketHoldService::total($lines),
            'ticketCount' => $lines->sum(fn ($l) => $l->count()),
            'otherDrawSelection' => $lines->isNotEmpty() && $lines->first()->drawId !== $draw?->id,
        ]);
    }
}
