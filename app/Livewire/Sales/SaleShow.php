<?php

namespace App\Livewire\Sales;

use App\Exceptions\BusinessRuleException;
use App\Models\Sale;
use App\Services\SaleService;
use App\Support\Receipt;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Receipt / invoice page (step 4 of a sale) with print, PDF, WhatsApp and cancel. */
#[Title('Receipt')]
class SaleShow extends Component
{
    public Sale $sale;

    /** Set when arriving straight from checkout. */
    #[Url(except: false)]
    public bool $new = false;

    public bool $showCancel = false;

    public string $cancelReason = '';

    public function mount(Sale $sale): void
    {
        $this->authorize('view', $sale);
        $this->sale = $sale;
    }

    public function openCancel(): void
    {
        $this->authorize('cancel', $this->sale);
        $this->reset('cancelReason');
        $this->resetValidation();
        $this->showCancel = true;
    }

    public function cancelSale(SaleService $sales): void
    {
        $this->authorize('cancel', $this->sale);
        $this->validate(['cancelReason' => ['required', 'string', 'min:3', 'max:255']], ['cancelReason.required' => 'A reason is required to cancel a sale.']);

        try {
            $this->sale = $sales->cancel($this->sale, auth()->user(), $this->cancelReason);
        } catch (BusinessRuleException $e) {
            $this->addError('cancelReason', $e->getMessage());

            return;
        }

        $this->showCancel = false;
        $this->new = false;
        $this->dispatch('notify', message: "{$this->sale->invoice_no} cancelled. Its tickets are back in stock.");
    }

    public function render()
    {
        $this->sale->refresh()->load(['draw.lottery', 'customer', 'seller:id,name', 'canceller:id,name', 'payments', 'items.setType']);

        return view('livewire.sales.sale-show', [
            'receipt' => new Receipt($this->sale),
        ]);
    }
}
