<?php

namespace App\Livewire\Draws;

use App\Enums\DrawStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Requests\DrawRequest;
use App\Models\Draw;
use App\Models\Lottery;
use App\Services\DrawService;
use App\Services\UnsoldService;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Draws')]
class DrawIndex extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $lotteryFilter = '';

    #[Url(except: 'open')]
    public string $statusFilter = 'open';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $lottery_id = '';

    public string $draw_number = '';

    public string $draw_date = '';

    /** HTML datetime-local value, e.g. 2026-12-01T13:00 */
    public string $sale_close_at = '';

    public string $face_price = '';

    public bool $open_now = true;

    /** Quick "change close time" dialog. */
    public ?int $closeTimeDrawId = null;

    public string $newCloseAt = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Draw::class);
    }

    public function updatedLotteryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize('create', Draw::class);
        $this->resetForm();

        if ($this->lotteryFilter !== '') {
            $this->lottery_id = $this->lotteryFilter;
            $this->updatedLotteryId();
        }

        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $draw = Draw::findOrFail($id);
        $this->authorize('update', $draw);

        $this->resetForm();
        $this->editingId = $draw->id;
        $this->lottery_id = (string) $draw->lottery_id;
        $this->draw_number = $draw->draw_number;
        $this->draw_date = $draw->draw_date->toDateString();
        $this->sale_close_at = $draw->sale_close_at->format('Y-m-d\TH:i');
        $this->face_price = (string) $draw->face_price;
        $this->showForm = true;
    }

    /** Picking a lottery suggests the next draw number and copies its face price. */
    public function updatedLotteryId(): void
    {
        if ($this->editingId || ! $lottery = Lottery::find((int) $this->lottery_id)) {
            return;
        }

        $this->draw_number = app(DrawService::class)->suggestNextNumber($lottery);
        $this->face_price = (string) $lottery->face_price;

        // Weekly lottery with a draw day: next date on that day, sales close 1:00 PM.
        if ($next = $lottery->nextDrawDate()) {
            $this->draw_date = $next->toDateString();
            $this->sale_close_at = $this->draw_date.'T13:00';
        }
    }

    /** Default sale close: 1:00 PM on the draw date (draws are at 3 PM). */
    public function updatedDrawDate(): void
    {
        if ($this->draw_date !== '' && $this->sale_close_at === '') {
            $this->sale_close_at = $this->draw_date.'T13:00';
        }
    }

    public function save(DrawService $draws): void
    {
        $draw = $this->editingId ? Draw::findOrFail($this->editingId) : null;
        $this->authorize($draw ? 'update' : 'create', $draw ?? Draw::class);

        $data = $this->validate(DrawRequest::rulesFor($draw), DrawRequest::messagesArray());

        try {
            $draw ? $draws->update($draw, $data, auth()->user()) : $draws->create($data, auth()->user());
        } catch (BusinessRuleException $e) {
            $this->addError('sale_close_at', $e->getMessage());

            return;
        }

        $this->showForm = false;
        $this->resetForm();
        $this->dispatch('notify', message: 'Draw saved.');
    }

    public function openForSale(int $id, DrawService $draws): void
    {
        $draw = Draw::findOrFail($id);
        $this->authorize('open', $draw);

        $this->attempt(fn () => $draws->openForSale($draw, auth()->user()), "{$draw->draw_number} is now on sale.");
    }

    public function closeNow(int $id, UnsoldService $unsold): void
    {
        $draw = Draw::findOrFail($id);
        $this->authorize('close', $draw);

        $count = $unsold->closeDraw($draw, auth()->user(), 'manual');
        $this->dispatch('notify', message: "{$draw->draw_number} closed. {$count} ticket(s) marked unsold.");
    }

    public function editCloseTime(int $id): void
    {
        $draw = Draw::findOrFail($id);
        $this->authorize('update', $draw);

        $this->resetValidation();
        $this->closeTimeDrawId = $draw->id;
        $this->newCloseAt = $draw->sale_close_at->format('Y-m-d\TH:i');
    }

    public function saveCloseTime(DrawService $draws): void
    {
        $draw = Draw::findOrFail($this->closeTimeDrawId);
        $this->authorize('update', $draw);

        $this->validate(['newCloseAt' => ['required', 'date']]);

        try {
            $draws->changeSaleClose($draw, Carbon::parse($this->newCloseAt), auth()->user());
        } catch (BusinessRuleException $e) {
            $this->addError('newCloseAt', $e->getMessage());

            return;
        }

        $this->closeTimeDrawId = null;
        $this->dispatch('notify', message: "Sale close time for {$draw->draw_number} updated.");
    }

    public function delete(int $id, DrawService $draws): void
    {
        $draw = Draw::findOrFail($id);
        $this->authorize('delete', $draw);

        $this->attempt(fn () => $draws->delete($draw, auth()->user()), 'Draw deleted.');
    }

    public function cancel(): void
    {
        $this->showForm = false;
        $this->closeTimeDrawId = null;
        $this->resetForm();
    }

    private function attempt(callable $action, string $success): void
    {
        try {
            $action();
            $this->dispatch('notify', message: $success);
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', message: $e->getMessage(), type: 'error');
        }
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'lottery_id', 'draw_number', 'draw_date', 'sale_close_at', 'face_price', 'open_now']);
        $this->resetValidation();
    }

    public function render()
    {
        $draws = Draw::query()->soldHere()
            ->with('lottery')
            ->withStockCounts()
            ->when($this->lotteryFilter !== '', fn ($q) => $q->where('lottery_id', $this->lotteryFilter))
            ->when($this->statusFilter === 'open', fn ($q) => $q->open())
            ->when(in_array($this->statusFilter, ['closed', 'resulted', 'draft', 'on_sale'], true), fn ($q) => $q->where('status', $this->statusFilter))
            ->orderByRaw("FIELD(status, 'on_sale', 'draft', 'closed', 'resulted')")
            ->orderBy('draw_date', $this->statusFilter === 'open' ? 'asc' : 'desc')
            ->paginate(20);

        return view('livewire.draws.draw-index', [
            'draws' => $draws,
            'lotteries' => Lottery::query()->soldHere()->orderBy('name')->get(['id', 'name', 'code', 'is_active']),
            'statuses' => DrawStatus::cases(),
        ]);
    }
}
