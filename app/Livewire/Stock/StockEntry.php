<?php

namespace App\Livewire\Stock;

use App\Enums\Permission;
use App\Exceptions\BusinessRuleException;
use App\Http\Requests\StockEntryRequest;
use App\Models\Draw;
use App\Models\SetType;
use App\Models\StockBatch;
use App\Services\StockAdjustmentService;
use App\Services\StockImportService;
use App\Support\StockPreview;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Owner screen to add stock to a draw: range, set or file import.
 * Every entry is previewed; nothing is saved until "Confirm".
 */
#[Title('Add stock')]
class StockEntry extends Component
{
    use WithFileUploads;

    public Draw $draw;

    #[Url(except: 'range')]
    public string $tab = 'range';

    /** @var list<string> */
    public array $rangeSeries = [];

    public string $rangeFrom = '';

    public string $rangeTo = '';

    public string $setTypeId = '';

    public string $setNumbers = '';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $upload = null;

    public ?string $previewToken = null;

    /** @var array<string, mixed> StockPreview::summary() */
    public array $preview = [];

    public function mount(Draw $draw): void
    {
        $this->authorize(Permission::ManageStock->value);
        $this->draw = $draw->load('lottery.setSeries');

        if (! in_array($this->tab, ['range', 'set', 'import'], true)) {
            $this->tab = 'range';
        }

        $this->setTypeId = (string) ($this->setTypes->first(fn (SetType $t) => ! $t->isSingle())?->id ?? '');
    }

    /** Any input change invalidates an existing preview. */
    public function updated(string $property): void
    {
        if (str_starts_with($property, 'range') || str_starts_with($property, 'set') || $property === 'upload' || $property === 'tab') {
            $this->discardPreview();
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
        $this->reset(['rangeFrom', 'rangeTo', 'setNumbers', 'upload', 'previewToken', 'preview']);
        $this->draw->refresh();

        $skipped = $preview->validCount() - $batch->ticket_count;
        $this->dispatch('notify', message: "Added {$batch->ticket_count} ticket(s) to {$this->draw->draw_number}.".($skipped ? " {$skipped} were already added by someone else." : ''));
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
        $this->preview = $preview->summary();
        $this->previewToken = $preview->canCommit() ? $service->remember($preview, auth()->user()) : null;
    }

    public function render()
    {
        $draw = Draw::query()->withStockCounts()->find($this->draw->id);

        return view('livewire.stock.stock-entry', [
            'counts' => $draw,
            'batches' => StockBatch::query()->where('draw_id', $this->draw->id)->with('user:id,name')->withCount('tickets')->latest()->limit(15)->get(),
        ]);
    }
}
