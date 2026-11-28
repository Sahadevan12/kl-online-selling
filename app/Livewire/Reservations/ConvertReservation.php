<?php

namespace App\Livewire\Reservations;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\TakesPayment;
use App\Models\Draw;
use App\Models\Reservation;
use App\Payments\PaymentMethodRegistry;
use App\Services\SaleService;
use App\Services\TicketHoldService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The reserved customer is at the counter: take payment and sell the tickets. */
#[Title('Collect reservation')]
class ConvertReservation extends Component
{
    use TakesPayment;

    #[Locked]
    public int $reservationId = 0;

    public function mount(Reservation $reservation)
    {
        $reservation->refresh();

        if (! auth()->user()->can('convert', $reservation)) {
            session()->flash('error', 'That reservation is no longer active. Its tickets may be back in stock.');

            return $this->redirectRoute('reservations.index', navigate: true);
        }

        $this->reservationId = $reservation->id;
        $this->initPaymentMethod();
    }

    #[Computed]
    public function reservation(): Reservation
    {
        return Reservation::with(['customer', 'draw.lottery', 'creator:id,name'])->findOrFail($this->reservationId);
    }

    #[Computed]
    public function lines(): Collection
    {
        return app(TicketHoldService::class)->linesForReservation($this->reservation);
    }

    #[Computed]
    public function total(): string
    {
        return TicketHoldService::total($this->lines);
    }

    #[Computed]
    public function draw(): ?Draw
    {
        return $this->reservation->draw;
    }

    protected function gatewayCustomer(): array
    {
        return ['phone' => $this->reservation->customer->phone, 'name' => $this->reservation->customer->name];
    }

    protected function gatewayReservation(): ?Reservation
    {
        return $this->reservation;
    }

    public function complete(SaleService $sales, PaymentMethodRegistry $registry)
    {
        $this->authorize('convert', $this->reservation);

        if (! $payment = $this->validatedPayment($registry)) {
            return null;
        }
        [$method, $input] = $payment;

        $customer = $this->reservation->customer;

        try {
            $sale = $sales->completeSale(auth()->user(), ['phone' => $customer->phone, 'name' => $customer->name], $method, $input, $this->reservation);
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', message: $e->getMessage(), type: 'error');

            return null;
        }

        session()->flash('success', "Reservation collected: sale {$sale->invoice_no}.");

        return $this->redirectRoute('sales.show', ['sale' => $sale->id, 'new' => 1], navigate: true);
    }

    public function render()
    {
        return view('livewire.reservations.convert-reservation');
    }
}
