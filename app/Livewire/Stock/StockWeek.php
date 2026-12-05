<?php

namespace App\Livewire\Stock;

use App\Enums\LotteryCategory;
use App\Enums\Permission;
use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Requests\DrawRequest;
use App\Models\Draw;
use App\Models\Lottery;
use App\Models\Ticket;
use App\Services\DrawService;
use App\Support\KeralaLotteries;
use App\Support\ShopLotteries;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Owner's stock home: the next seven days in order, starting today, each
 * with the lottery drawn that day. Tap a day to start its draw (if it
 * isn't there yet) and go straight to scanning tickets in.
 */
#[Title('Stock this week')]
class StockWeek extends Component
{
    /** "Start draw" form (keys match DrawRequest). */
    public ?int $lottery_id = null;

    public string $draw_number = '';

    public string $draw_date = '';

    public string $sale_close_at = '';

    public string $face_price = '';

    public bool $open_now = true;

    public function mount(): void
    {
        $this->authorize(Permission::ManageStock->value);
    }

    /**
     * @return list<array{date: Carbon, today: bool, entries: list<array{lottery: Lottery, draw: ?Draw, closed: bool}>}>
     */
    #[Computed]
    public function days(): array
    {
        $from = now()->startOfDay();
        $to = $from->copy()->addDays(6);

        $weekly = Lottery::query()->active()->soldHere()->where('category', LotteryCategory::Weekly->value)->whereNotNull('draw_day')->orderBy('name')->get()->groupBy('draw_day');
        $draws = Draw::query()->soldHere()->with('lottery')->withStockCounts()
            ->whereBetween('draw_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('sale_close_at')->get();
        $this->attachPhotoMissing($draws);

        $days = [];
        for ($date = $from->copy(); $date->lte($to); $date->addDay()) {
            $onDay = $draws->filter(fn (Draw $d) => $d->draw_date->isSameDay($date));
            $closeAt = $date->copy()->setTime(13, 0);
            $entries = [];

            foreach ($weekly->get($date->dayOfWeek, collect()) as $lottery) {
                $draw = $onDay->firstWhere('lottery_id', $lottery->id);
                $entries[] = ['lottery' => $lottery, 'draw' => $draw, 'closed' => $draw ? ! $draw->acceptsStock() : $closeAt->isPast()];
            }
            // Bumpers and other draws that fall on this day.
            foreach ($onDay->reject(fn (Draw $d) => collect($entries)->contains(fn ($e) => $e['draw']?->id === $d->id)) as $draw) {
                $entries[] = ['lottery' => $draw->lottery, 'draw' => $draw, 'closed' => ! $draw->acceptsStock()];
            }

            $days[] = ['date' => $date->copy(), 'today' => $date->isToday(), 'entries' => $entries];
        }

        return $days;
    }

    /** Open draws after this week (usually bumpers), so their stock can go in early. */
    #[Computed]
    public function later()
    {
        $draws = Draw::query()->soldHere()->with('lottery')->withStockCounts()->open()
            ->where('draw_date', '>', now()->addDays(6)->toDateString())
            ->orderBy('draw_date')->limit(10)->get();
        $this->attachPhotoMissing($draws);

        return $draws;
    }

    #[Computed]
    public function needsSetup(): bool
    {
        if (! Lottery::query()->soldHere()->exists()) {
            return true;
        }

        return ShopLotteries::sells(LotteryCategory::Weekly)
            && ! Lottery::query()->where('category', LotteryCategory::Weekly->value)->whereNotNull('draw_day')->exists();
    }

    public function addKeralaLotteries(): void
    {
        $this->authorize('create', Lottery::class);
        $count = KeralaLotteries::install();
        unset($this->days, $this->needsSetup);
        $this->dispatch('notify', message: $count ? 'Kerala lotteries are set up. Check the price and series of each on the Lotteries page.' : 'Kerala lotteries are already set up.');
    }

    /** Open the "start draw" sheet for a lottery on a date. */
    public function startDraw(int $lotteryId, string $date, DrawService $draws): void
    {
        $this->authorize('create', Draw::class);
        $lottery = Lottery::findOrFail($lotteryId);

        $this->resetValidation();
        $this->lottery_id = $lottery->id;
        $this->draw_date = Carbon::parse($date)->toDateString();
        $this->sale_close_at = $this->draw_date.'T13:00';
        $this->draw_number = $draws->suggestNextNumber($lottery);
        $this->face_price = (string) $lottery->face_price;
    }

    public function createDraw(DrawService $draws)
    {
        $this->authorize('create', Draw::class);
        $data = $this->validate(DrawRequest::rulesFor(null), DrawRequest::messagesArray());

        try {
            $draw = $draws->create($data, auth()->user());
        } catch (BusinessRuleException $e) {
            $this->addError('draw_number', $e->getMessage());

            return null;
        }

        session()->flash('success', "{$draw->lottery->name} {$draw->draw_number} is ready. Scan the tickets in.");

        return $this->redirectRoute('stock.add', ['draw' => $draw->id, 'tab' => 'scan'], navigate: true);
    }

    public function cancelStart(): void
    {
        $this->reset(['lottery_id', 'draw_number', 'draw_date', 'sale_close_at', 'face_price']);
        $this->resetValidation();
    }

    /** Adds photo_missing_count to each draw. */
    private function attachPhotoMissing($draws): void
    {
        $missing = Ticket::query()->whereIn('draw_id', $draws->pluck('id'))
            ->where('status', TicketStatus::Available->value)->whereNull('photo_id')
            ->selectRaw('draw_id, COUNT(*) AS n')->groupBy('draw_id')->pluck('n', 'draw_id');

        $draws->each(fn (Draw $d) => $d->setAttribute('photo_missing_count', (int) ($missing[$d->id] ?? 0)));
    }

    public function render()
    {
        return view('livewire.stock.stock-week', [
            'startLottery' => $this->lottery_id ? Lottery::find($this->lottery_id) : null,
        ]);
    }
}
