<?php

namespace App\Livewire\Lotteries;

use App\Enums\LotteryCategory;
use App\Http\Requests\LotteryRequest;
use App\Models\Lottery;
use App\Models\LotterySetSeries;
use App\Models\SetType;
use App\Models\Ticket;
use App\Support\KeralaLotteries;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Lotteries')]
class LotteryIndex extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $code = '';

    public string $category = 'weekly';

    /** Weekly: day of week 0–6; bumper: month 1–12 ('' = not set). */
    public string $draw_day = '';

    public string $draw_month = '';

    public string $face_price = '50.00';

    public string $first_prize = '';

    /** Comma / space separated series names as typed. */
    public string $seriesText = '';

    public bool $is_active = true;

    /** @var array<int, list<string>> set_type_id => chosen series for partial sets */
    public array $partialSeries = [];

    public function mount(): void
    {
        $this->authorize('viewAny', Lottery::class);
    }

    /** @return list<string> */
    #[Computed]
    public function parsedSeries(): array
    {
        $parts = preg_split('/[\s,;]+/', strtoupper($this->seriesText), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values($parts);
    }

    /** Partial set types (e.g. Half set) that apply to the chosen category. */
    #[Computed]
    public function partialSetTypes()
    {
        $category = LotteryCategory::tryFrom($this->category) ?? LotteryCategory::Weekly;

        return SetType::query()->active()->ordered()->forCategory($category)
            ->whereNotNull('series_count')->where('series_count', '>', 1)
            ->get();
    }

    public function create(): void
    {
        $this->authorize('create', Lottery::class);
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $lottery = Lottery::with('setSeries')->findOrFail($id);
        $this->authorize('update', $lottery);

        $this->resetForm();
        $this->editingId = $lottery->id;
        $this->name = $lottery->name;
        $this->code = $lottery->code;
        $this->category = $lottery->category->value;
        $this->draw_day = $lottery->draw_day === null ? '' : (string) $lottery->draw_day;
        $this->draw_month = $lottery->draw_month === null ? '' : (string) $lottery->draw_month;
        $this->face_price = (string) $lottery->face_price;
        $this->first_prize = (string) $lottery->first_prize;
        $this->seriesText = implode(', ', $lottery->series);
        $this->is_active = $lottery->is_active;

        foreach ($this->partialSetTypes as $type) {
            $this->partialSeries[$type->id] = $type->seriesFor($lottery);
        }

        $this->showForm = true;
    }

    /** Fill the series box with code + letters, e.g. W → WA … WM. */
    public function generateSeries(): void
    {
        if (trim($this->code) === '') {
            $this->addError('code', 'Enter the lottery code first.');

            return;
        }

        $count = (LotteryCategory::tryFrom($this->category) ?? LotteryCategory::Weekly)->defaultSeriesCount();
        $this->seriesText = implode(', ', Lottery::suggestSeries($this->code, $count));
        $this->partialSeries = [];
    }

    public function updatedSeriesText(): void
    {
        // Drop chosen partial-set series that no longer exist.
        foreach ($this->partialSeries as $typeId => $chosen) {
            $this->partialSeries[$typeId] = array_values(array_intersect($this->parsedSeries, (array) $chosen));
        }
    }

    public function save(): void
    {
        $lottery = $this->editingId ? Lottery::findOrFail($this->editingId) : null;
        $this->authorize($lottery ? 'update' : 'create', $lottery ?? Lottery::class);

        $input = [
            'name' => trim($this->name),
            'code' => strtoupper(trim($this->code)),
            'category' => $this->category,
            'draw_day' => $this->category === 'weekly' && $this->draw_day !== '' ? (int) $this->draw_day : null,
            'draw_month' => $this->category === 'bumper' && $this->draw_month !== '' ? (int) $this->draw_month : null,
            'face_price' => $this->face_price,
            'first_prize' => trim($this->first_prize) ?: null,
            'series' => $this->parsedSeries,
            'is_active' => $this->is_active,
        ];

        $data = validator($input, LotteryRequest::rulesFor($lottery), LotteryRequest::messagesArray())->validate();

        // Series already used by stock can't be removed.
        if ($lottery) {
            $removed = array_diff($lottery->series, $data['series']);
            if ($removed) {
                $inUse = Ticket::query()->whereIn('series', $removed)
                    ->whereHas('draw', fn ($q) => $q->where('lottery_id', $lottery->id))
                    ->distinct()->pluck('series')->all();
                if ($inUse) {
                    throw ValidationException::withMessages(['seriesText' => 'These series already have stock and can\'t be removed: '.implode(', ', $inUse).'.']);
                }
            }
        }

        // Partial sets: exactly N series, all from this lottery.
        $partials = [];
        foreach ($this->partialSetTypes as $type) {
            $chosen = array_values(array_intersect($data['series'], (array) ($this->partialSeries[$type->id] ?? [])));

            if ($chosen === []) {
                continue; // default: first N series
            }

            if (count($chosen) !== $type->series_count) {
                throw ValidationException::withMessages(["partialSeries.{$type->id}" => "{$type->name} needs exactly {$type->series_count} series (you picked ".count($chosen).').']);
            }

            $partials[$type->id] = $chosen;
        }

        DB::transaction(function () use (&$lottery, $data, $partials) {
            if ($lottery) {
                $lottery->update($data);
                log_activity('lottery.updated', $lottery, ['changes' => $lottery->getChanges()]);
            } else {
                $lottery = Lottery::create($data);
                log_activity('lottery.created', $lottery, ['code' => $lottery->code]);
            }

            $lottery->setSeries()->whereNotIn('set_type_id', array_keys($partials))->delete();
            foreach ($partials as $typeId => $series) {
                LotterySetSeries::updateOrCreate(
                    ['lottery_id' => $lottery->id, 'set_type_id' => $typeId],
                    ['series' => $series],
                );
            }
        });

        $this->showForm = false;
        $this->resetForm();
        $this->dispatch('notify', message: 'Lottery saved.');
    }

    /** Add the Kerala lotteries this shop doesn't have yet. Existing ones are left as they are. */
    public function addKeralaLotteries(): void
    {
        $this->authorize('create', Lottery::class);

        $added = [];
        DB::transaction(function () use (&$added) {
            foreach (KeralaLotteries::missing() as $data) {
                $lottery = Lottery::create($data + ['is_active' => true]);
                log_activity('lottery.created', $lottery, ['code' => $lottery->code]);
                $added[] = $lottery->name;
            }
        });

        $this->dispatch('notify', message: $added ? 'Added '.count($added).' lotteries. Check the price and series of each against a real ticket.' : 'All Kerala lotteries are already added.');
    }

    public function toggleActive(int $id): void
    {
        $lottery = Lottery::findOrFail($id);
        $this->authorize('update', $lottery);

        $lottery->update(['is_active' => ! $lottery->is_active]);
        log_activity($lottery->is_active ? 'lottery.activated' : 'lottery.deactivated', $lottery);

        $this->dispatch('notify', message: $lottery->is_active ? "{$lottery->name} activated." : "{$lottery->name} deactivated.");
    }

    public function delete(int $id): void
    {
        $lottery = Lottery::findOrFail($id);
        $this->authorize('delete', $lottery);

        log_activity('lottery.deleted', null, ['name' => $lottery->name, 'code' => $lottery->code]);
        $lottery->delete();

        $this->dispatch('notify', message: 'Lottery deleted.');
    }

    public function cancel(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'code', 'category', 'draw_day', 'draw_month', 'face_price', 'first_prize', 'seriesText', 'is_active', 'partialSeries']);
        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.lotteries.lottery-index', [
            'lotteries' => Lottery::query()->withCount('draws')->orderByDesc('is_active')->orderByDesc('category')
                ->orderByRaw('(draw_day + 6) % 7')->orderBy('draw_month')->orderBy('name')->get(),
            'missingCount' => count(KeralaLotteries::missing()),
            'categories' => LotteryCategory::cases(),
        ]);
    }
}
