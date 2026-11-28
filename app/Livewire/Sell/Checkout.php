<?php

namespace App\Livewire\Sell;

use App\Enums\Permission;
use App\Exceptions\BusinessRuleException;
use App\Http\Requests\CustomerRequest;
use App\Livewire\Concerns\TakesPayment;
use App\Models\Customer;
use App\Models\Draw;
use App\Models\Reservation;
use App\Payments\Youpi\YoupiGateway;
use App\Payments\PaymentMethodRegistry;
use App\Services\ReservationService;
use App\Services\SaleService;
use App\Services\TicketHoldService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Steps after the picker: 1 review → 2 customer → 3 payment → receipt.
 * Alternatively, after the customer step the selection can be reserved
 * for a phone customer instead of paid now.
 */
#[Title('Checkout')]
class Checkout extends Component
{
    use TakesPayment;

    /** review | customer | payment */
    public string $step = 'review';

    /** sale | reserve */
    public string $mode = 'sale';

    public string $customerPhone = '';

    public string $customerName = '';

    public string $customerNotes = '';

    public bool $returningCustomer = false;

    /** The hold timer is restarted once, when the payment step opens. */
    public bool $holdsExtended = false;

    public function mount(TicketHoldService $holds)
    {
        $this->authorize(Permission::SellTickets->value);

        if ($holds->linesFor(auth()->user())->isEmpty()) {
            session()->flash('error', 'Your selection is empty or its hold expired. Pick the tickets again.');

            return $this->redirectRoute('sell.index', navigate: true);
        }

        $this->initPaymentMethod();
    }

    // ---------------------------------------------------------------
    // Data
    // ---------------------------------------------------------------

    #[Computed]
    public function lines(): Collection
    {
        return app(TicketHoldService::class)->linesFor(auth()->user());
    }

    #[Computed]
    public function total(): string
    {
        return TicketHoldService::total($this->lines);
    }

    #[Computed]
    public function draw(): ?Draw
    {
        return $this->lines->isNotEmpty() ? Draw::with('lottery')->find($this->lines->first()->drawId) : null;
    }

    #[Computed]
    public function canReserve(): bool
    {
        return auth()->user()->can(Permission::ManageReservations->value);
    }

    // ---------------------------------------------------------------
    // Steps
    // ---------------------------------------------------------------

    public function toCustomer(string $mode = 'sale'): void
    {
        if ($mode === 'reserve' && ! $this->canReserve) {
            abort(403);
        }

        if ($this->ensureSelection()) {
            $this->mode = $mode === 'reserve' ? 'reserve' : 'sale';
            $this->step = 'customer';
        }
    }

    /** Auto-fill name and notes when the phone number belongs to a customer. */
    public function updatedCustomerPhone(): void
    {
        $phone = CustomerRequest::normalisePhone($this->customerPhone);
        $this->customerPhone = $phone;
        $this->returningCustomer = false;

        if (strlen($phone) === 10 && $customer = Customer::where('phone', $phone)->first()) {
            $this->customerName = $customer->name;
            $this->customerNotes = (string) $customer->notes;
            $this->returningCustomer = true;
        }
    }

    public function toPayment(TicketHoldService $holds): void
    {
        $this->validateCustomer();

        if (! $this->ensureSelection()) {
            return;
        }

        if (! $this->holdsExtended) {
            $holds->extend(auth()->user());
            $this->holdsExtended = true;
            unset($this->lines);
        }

        $this->step = 'payment';
    }

    public function back(): void
    {
        $this->resetValidation();
        $this->step = $this->step === 'payment' ? 'customer' : 'review';
    }

    public function complete(SaleService $sales, PaymentMethodRegistry $registry)
    {
        $this->authorize(Permission::SellTickets->value);
        $this->validateCustomer();

        if (! $payment = $this->validatedPayment($registry)) {
            return null;
        }
        [$method, $input] = $payment;

        try {
            $sale = $sales->completeSale(auth()->user(), $this->customerData(), $method, $input);
        } catch (BusinessRuleException $e) {
            unset($this->lines);
            $this->dispatch('notify', message: $e->getMessage(), type: 'error');

            return null;
        }

        session()->flash('success', "Sale {$sale->invoice_no} completed.");

        return $this->redirectRoute('sales.show', ['sale' => $sale->id, 'new' => 1], navigate: true);
    }

    /** Keep the selection aside for a phone customer instead of selling now. */
    public function reserve(ReservationService $reservations)
    {
        $this->authorize(Permission::ManageReservations->value);
        $this->validateCustomer();

        try {
            $reservation = $reservations->createFromSelection(auth()->user(), $this->customerData(), trim($this->customerNotes) ?: null);
        } catch (BusinessRuleException $e) {
            unset($this->lines);
            $this->dispatch('notify', message: $e->getMessage(), type: 'error');

            return null;
        }

        session()->flash('success', "Reserved {$reservation->ticket_count} ticket(s) for {$this->customerName} until {$reservation->expires_at->format('h:i A, d M')}.");

        return $this->redirectRoute('reservations.index', ['highlight' => $reservation->id], navigate: true);
    }

    /** Customer walked away: put everything back. */
    public function abandon(TicketHoldService $holds)
    {
        if ($this->gateway) {
            app(YoupiGateway::class)->cancel($this->gateway);
        }

        $count = $holds->releaseAll(auth()->user());
        session()->flash('success', "Sale cancelled. {$count} ticket(s) released.");

        return $this->redirectRoute('sell.index', navigate: true);
    }

    // Used by the shared selection summary.
    public function releaseLine(string $group, TicketHoldService $holds): void
    {
        $holds->release(auth()->user(), $group);
        unset($this->lines);
    }

    public function clearSelection(TicketHoldService $holds)
    {
        return $this->abandon($holds);
    }

    protected function gatewayCustomer(): array
    {
        return ['phone' => $this->customerPhone, 'name' => trim($this->customerName)];
    }

    protected function gatewayReservation(): ?Reservation
    {
        return null;
    }

    private function validateCustomer(): void
    {
        $this->customerPhone = CustomerRequest::normalisePhone($this->customerPhone);
        $this->validate(CustomerRequest::rulesArray(), CustomerRequest::messagesArray());
    }

    /** @return array{phone: string, name: string, notes: ?string} */
    private function customerData(): array
    {
        return [
            'phone' => $this->customerPhone,
            'name' => trim($this->customerName),
            'notes' => trim($this->customerNotes) ?: null,
        ];
    }

    private function ensureSelection(): bool
    {
        unset($this->lines);

        if ($this->lines->isEmpty()) {
            $this->dispatch('notify', message: 'The hold expired and the tickets went back to stock. Pick them again.', type: 'error');

            return false;
        }

        return true;
    }

    public function render()
    {
        $lines = $this->lines;

        return view('livewire.sell.checkout', [
            'lines' => $lines,
            'draw' => $this->draw,
            'total' => $this->total,
            'ticketCount' => $lines->sum(fn ($l) => $l->count()),
        ]);
    }
}
