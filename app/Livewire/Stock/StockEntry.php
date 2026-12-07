<?php

namespace App\Livewire\Stock;

use App\Enums\Permission;
use App\Enums\StockEntryMethod;
use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Requests\StockEntryRequest;
use App\Models\Draw;
use App\Models\SetType;
use App\Models\StockBatch;
use App\Models\Ticket;
use App\Models\TicketPhoto;
use App\Services\StockAdjustmentService;
use App\Services\StockImportService;
use App\Services\TicketPhotoService;
use App\Support\StockPreview;
use App\Support\TicketCode;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Owner screen to add stock to a draw: barcode scan, range, set or file
 * import (every entry is previewed; nothing is saved until "Confirm"), and
 * ticket photos for the customer link.
 */
#[Title('Add tickets')]
class StockEntry extends Component
{
    use WithFileUploads;

    public Draw $draw;

    /** Add modes like the agent apps: Single, Full set, Range, Scan; then Photos and Excel. */
    public const TABS = ['single', 'set', 'range', 'scan', 'photo', 'import'];

    #[Url(except: 'single')]
    public string $tab = 'single';

    /** Shown after a save: added, skipped and value. */
    public array $lastSaved = [];

    /** @var list<string> */
    public array $rangeSeries = [];

    public string $rangeFrom = '';

    public string $rangeTo = '';

    public string $setTypeId = '';

    public string $setNumbers = '';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $upload = null;

    /** Photo tab: the number in the photo and which of its series it shows. */
    #[Url(as: 'number', except: '')]
    public string $photoNumber = '';

    /** @var list<string> */
    public array $photoSeries = [];

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $photo = null;

    /** Photo tab list: only the tickets of this stock entry (set after a scan). */
    #[Url(as: 'batch')]
    public ?int $photoBatch = null;

    /** Photo tab list: number filter. */
    public string $photoSearch = '';

    public ?string $previewToken = null;

    /** Rows the confirmed preview skipped (duplicates, bad codes). */
    private ?int $previewErrorCount = null;

    /** @var array<string, mixed> StockPreview::summary() */
    public array $preview = [];

    public function mount(Draw $draw): void
    {
        $this->authorize(Permission::ManageStock->value);
        $this->draw = $draw->load('lottery.setSeries');

        // Older links: ?tab=type[&mode=range] opened the set or range form.
        if ($this->tab === 'type') {
            $this->tab = request()->query('mode') === 'range' ? 'range' : 'set';
        }
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'single';
        }

        if ($this->photoNumber !== '') {
            $this->updatedPhotoNumber();
        }

        $this->setTypeId = (string) ($this->setTypes->first(fn (SetType $t) => ! $t->isSingle())?->id ?? '');
    }

    /** Any input change invalidates an existing preview. */
    public function updated(string $property): void
    {
        if (str_starts_with($property, 'photo')) {
            return;
        }

        if (str_starts_with($property, 'range') || str_starts_with($property, 'set') || in_array($property, ['upload', 'tab'], true)) {
            $this->discardPreview();
            $this->lastSaved = [];
        }
    }

    /** Set types usable for this lottery, singles excluded (use range for singles). */
    #[Computed]
    public function setTypes()
    {
        return SetType::query()->active()->ordered()->forCategory($this->draw->lottery->category)->get()
            ->reject(fn (SetType $t) => $t->isSingle())
            ->values();
    }

    /** @return list<string> */
    #[Computed]
    public function selectedSetSeries(): array
    {
        $type = $this->setTypes->firstWhere('id', (int) $this->setTypeId);

        return $type ? $type->seriesFor($this->draw->lottery) : [];
    }

    /** After a save: photograph just the tickets of that entry. */
    public function photographLast(): void
    {
        if ($this->lastSaved) {
            $this->tab = 'photo';
            $this->photoBatch = $this->lastSaved['batch'];
            $this->photoSearch = '';
            $this->lastSaved = [];
            unset($this->photoList);
        }
    }

    public function toggleAllSeries(): void
    {
        $all = $this->draw->series();
        $this->rangeSeries = count($this->rangeSeries) === count($all) ? [] : $all;
        $this->discardPreview();
    }

    public function previewRange(StockImportService $service): void
    {
        $this->validate(StockEntryRequest::rangeRules(), StockEntryRequest::messagesArray());
        $this->storePreview($service->previewRange($this->draw, $this->rangeSeries, $this->rangeFrom, $this->rangeTo), $service);
    }

    public function previewSet(StockImportService $service): void
    {
        $this->validate(StockEntryRequest::setRules(), StockEntryRequest::messagesArray());
        $this->storePreview($service->previewSets($this->draw, SetType::findOrFail((int) $this->setTypeId), $this->setNumbers), $service);
    }

    /**
     * Scanned codes. $as = 'single' adds each scanned ticket; 'set' adds
     * the scanned number in every series of the chosen set type.
     *
     * @param  list<string>  $codes
     */
    public function previewScan(array $codes, StockImportService $service, string $as = 'single', ?int $setTypeId = null): void
    {
        if (count($codes) > 2000) {
            $this->dispatch('notify', message: 'Save at most 2,000 scanned tickets at a time.', type: 'error');

            return;
        }

        $codes = array_map('strval', $codes);

        if ($as === 'set') {
            $type = $this->setTypes->firstWhere('id', (int) ($setTypeId ?: $this->setTypeId));
            if (! $type) {
                $this->dispatch('notify', message: 'Choose a set type first.', type: 'error');

                return;
            }
            $series = $this->draw->series();
            $numbers = collect($codes)->map(fn ($c) => TicketCode::parse($c, $series)['number'] ?? null)->filter()->unique()->values()->all();
            if ($numbers === []) {
                $this->dispatch('notify', message: "Couldn't read a ticket number from the scanned codes.", type: 'error');

                return;
            }
            $this->storePreview($service->previewSets($this->draw, $type, $numbers), $service);

            return;
        }

        $this->storePreview($service->previewScan($this->draw, $codes), $service);
    }

    /** Single mode: tickets typed one by one as "WA 123456". @param  list<string>  $codes */
    public function previewSingles(array $codes, StockImportService $service): void
    {
        if (count($codes) > 2000) {
            $this->dispatch('notify', message: 'Save at most 2,000 tickets at a time.', type: 'error');

            return;
        }

        $this->storePreview($service->previewScan($this->draw, array_map('strval', $codes), StockEntryMethod::Single), $service);
    }

    // ---------------------------------------------------------------
    // Ticket photos
    // ---------------------------------------------------------------

    /** Pick every in-stock series of the typed number. */
    public function updatedPhotoNumber(): void
    {
        $this->photoNumber = preg_replace('/\D/', '', $this->photoNumber);
        unset($this->photoTickets);
        $this->photoSeries = $this->photoTickets->pluck('series')->all();
        $this->resetErrorBag();
    }

    public function choosePhotoNumber(string $number): void
    {
        $this->photoNumber = $number;
        $this->updatedPhotoNumber();
    }

    /** Tickets of the chosen number that are still in stock. */
    #[Computed]
    public function photoTickets()
    {
        if (! preg_match('/^\d{6}$/', $this->photoNumber)) {
            return collect();
        }

        return Ticket::query()
            ->where('draw_id', $this->draw->id)
            ->where('number', $this->photoNumber)
            ->whereIn('status', [TicketStatus::Available->value, TicketStatus::Held->value])
            ->with('photo:id,path,updated_at')
            ->orderBy('series')
            ->get(['id', 'series', 'number', 'status', 'photo_id']);
    }

    /** Tickets in stock for the one-tap photo list: without a photo first. */
    #[Computed]
    public function photoList()
    {
        $search = preg_replace('/\D/', '', $this->photoSearch);

        return Ticket::query()
            ->where('draw_id', $this->draw->id)
            ->whereIn('status', [TicketStatus::Available->value, TicketStatus::Held->value])
            ->when($this->photoBatch, fn ($q) => $q->where('stock_batch_id', $this->photoBatch))
            ->when($search !== '', fn ($q) => $q->where('number', 'like', $search.'%'))
            ->with('photo:id,path,updated_at')
            ->orderByRaw('photo_id IS NOT NULL')
            ->orderBy('number')->orderBy('series')
            ->limit(120)
            ->get(['id', 'series', 'number', 'status', 'photo_id']);
    }

    /** One-tap: the uploaded photo is for this one ticket. */
    public function saveTicketPhoto(int $ticketId, TicketPhotoService $photos): void
    {
        $this->authorize('manageStock', $this->draw);

        $ticket = Ticket::query()->where('draw_id', $this->draw->id)
            ->whereIn('status', [TicketStatus::Available->value, TicketStatus::Held->value])
            ->find($ticketId);
        if (! $ticket) {
            $this->photo = null;
            $this->dispatch('notify', message: 'That ticket is no longer in stock.', type: 'error');

            return;
        }

        $this->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:12288']], [
            'photo.required' => 'Take the photo again.',
            'photo.image' => 'That file is not a photo.',
        ]);

        try {
            $photos->attach($this->draw, $this->photo->getRealPath(), $ticket->number, [$ticket->series], auth()->user());
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', message: $e->getMessage(), type: 'error');

            return;
        } finally {
            $this->photo = null;
        }

        unset($this->photoList, $this->photoTickets, $this->numbersWithoutPhoto);
        $this->dispatch('notify', message: "Photo saved for {$ticket->series} {$ticket->number}.");
    }

    public function showAllPhotos(): void
    {
        $this->photoBatch = null;
        unset($this->photoList);
    }

    /** Numbers on sale that have no photo yet. */
    #[Computed]
    public function numbersWithoutPhoto()
    {
        return Ticket::query()
            ->where('draw_id', $this->draw->id)
            ->where('status', TicketStatus::Available->value)
            ->whereNull('photo_id')
            ->selectRaw('number, COUNT(*) AS tickets')
            ->groupBy('number')
            ->orderBy('number')
            ->limit(60)
            ->get();
    }

    public function savePhoto(TicketPhotoService $photos): void
    {
        $this->authorize('manageStock', $this->draw);

        $this->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
            'photoNumber' => ['required', 'regex:/^\d{6}$/'],
            'photoSeries' => ['required', 'array', 'min:1'],
            'photoSeries.*' => ['string', 'max:4'],
        ], [
            'photo.required' => 'Take or choose a photo first.',
            'photo.image' => 'That file is not a photo.',
            'photoNumber.required' => 'Enter the 6-digit number shown in the photo.',
            'photoNumber.regex' => 'Enter the 6-digit number shown in the photo.',
            'photoSeries.required' => 'Tick the series that are in the photo.',
        ]);

        try {
            $saved = $photos->attach($this->draw, $this->photo->getRealPath(), $this->photoNumber, $this->photoSeries, auth()->user());
        } catch (BusinessRuleException $e) {
            $this->addError('photo', $e->getMessage());

            return;
        }

        $done = $this->photoNumber;
        $count = $saved->tickets()->count();
        $this->photo = null;
        unset($this->photoTickets, $this->numbersWithoutPhoto);
        $this->dispatch('notify', message: "Photo saved for {$done} ({$count} ticket(s)). Customers see it on the link now.");

        // Straight on to the next number without a photo.
        $next = $this->numbersWithoutPhoto->first()?->number;
        if ($next) {
            $this->choosePhotoNumber($next);
        }
    }

    public function removePhoto(int $photoId, TicketPhotoService $photos): void
    {
        $this->authorize('manageStock', $this->draw);
        $photo = TicketPhoto::where('draw_id', $this->draw->id)->findOrFail($photoId);
        $photos->remove($photo, auth()->user());
        unset($this->photoTickets, $this->numbersWithoutPhoto);
        $this->dispatch('notify', message: 'Photo removed.');
    }

    public function previewImport(StockImportService $service): void
    {
        $this->validate(StockEntryRequest::importRules(), StockEntryRequest::messagesArray());
        $this->storePreview($service->previewImport($this->draw, $this->upload->getRealPath(), $this->upload->getClientOriginalExtension()), $service);
    }

    public function confirm(StockImportService $service): void
    {
        $this->authorize('manageStock', $this->draw);

        $preview = $this->previewToken ? $service->recall($this->previewToken, auth()->user()) : null;
        if (! $preview || $preview->drawId !== $this->draw->id) {
            $this->discardPreview();
            $this->dispatch('notify', message: 'The preview expired. Please preview again.', type: 'warning');

            return;
        }

        try {
            $batch = $service->commit($preview, auth()->user());
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', message: $e->getMessage(), type: 'error');

            return;
        }

        $service->forget($this->previewToken, auth()->user());
        $this->previewErrorCount = (int) ($this->preview['error_count'] ?? 0);
        $this->reset(['rangeFrom', 'rangeTo', 'setNumbers', 'upload', 'previewToken', 'preview']);
        $this->dispatch('stock-saved');
        $this->draw->refresh();

        $skipped = $preview->validCount() - $batch->ticket_count;
        $this->lastSaved = [
            'added' => $batch->ticket_count,
            'skipped' => ($this->previewErrorCount ?? 0) + $skipped,
            'value' => inr($batch->ticket_count * $this->draw->face_price),
            'batch' => $batch->id,
        ];

        // Scanned tickets: go straight on to taking a photo of each.
        if ($this->tab === 'scan' && $batch->ticket_count > 0) {
            $this->tab = 'photo';
            $this->photoBatch = $batch->id;
            $this->photoSearch = '';
            unset($this->photoList);
        }

        $this->dispatch('notify', message: "{$batch->ticket_count} ticket(s) added, {$this->lastSaved['skipped']} skipped, total {$this->lastSaved['value']}.");
    }

    public function discardPreview(): void
    {
        if ($this->previewToken) {
            app(StockImportService::class)->forget($this->previewToken, auth()->user());
        }

        $this->previewToken = null;
        $this->preview = [];
    }

    public function undoBatch(int $batchId, StockAdjustmentService $adjustments): void
    {
        $batch = StockBatch::where('draw_id', $this->draw->id)->findOrFail($batchId);
        $this->authorize('manageStock', $this->draw);

        try {
            $removed = $adjustments->undoBatch($batch, auth()->user());
            $this->dispatch('notify', message: "Removed {$removed} ticket(s) from that entry. Sold or held tickets were kept.");
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', message: $e->getMessage(), type: 'error');
        }
    }

    private function storePreview(StockPreview $preview, StockImportService $service): void
    {
        $this->discardPreview();
        $this->lastSaved = [];
        $this->preview = $preview->summary();
        $this->previewToken = $preview->canCommit() ? $service->remember($preview, auth()->user()) : null;
    }

    public function render()
    {
        $draw = Draw::query()->withStockCounts()->find($this->draw->id);

        return view('livewire.stock.stock-entry', [
            'counts' => $draw,
            'drawOptions' => Draw::query()->soldHere()->with('lottery:id,name')->open()->where('sale_close_at', '>', now())->orderBy('sale_close_at')->get()
                ->when(fn ($c) => ! $c->contains('id', $this->draw->id), fn ($c) => $c->prepend($this->draw)),
            'withoutPhoto' => Ticket::query()->where('draw_id', $this->draw->id)->where('status', TicketStatus::Available->value)->whereNull('photo_id')->count(),
            'batches' => StockBatch::query()->where('draw_id', $this->draw->id)->with('user:id,name')->withCount('tickets')->latest()->limit(15)->get(),
        ]);
    }
}
