<?php

namespace App\Livewire\Reservations;

use App\Enums\ReservationStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Reservation;
use App\Services\ReservationService;
use App\Services\TicketHoldService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Reservations')]
class ReservationIndex extends Component
{
    use WithPagination;

    #[Url(except: 'active')]
    public string $status = 'active';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 0)]
    public int $highlight = 0;

    public function mount(): void
    {
        $this->authorize('viewAny', Reservation::class);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function cancel(int $id, ReservationService $reservations): void
    {
        $reservation = Reservation::findOrFail($id);
        $this->authorize('cancel', $reservation);

        try {
            $reservations->cancel($reservation, auth()->user(), 'Cancelled at counter');
            $this->dispatch('notify', message: 'Reservation cancelled. Its tickets are back in stock.');
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', message: $e->getMessage(), type: 'error');
        }
    }

    public function render(ReservationService $reservations, TicketHoldService $holds)
    {
        $reservations->expireDue(); // lazy expiry on every refresh

        $term = trim($this->search);
        $digits = preg_replace('/\D/', '', $term);

        $list = Reservation::query()
            ->with(['customer:id,name,phone', 'draw:id,lottery_id,draw_number,draw_date,sale_close_at', 'draw.lottery:id,name', 'creator:id,name', 'sale:id,invoice_no'])
            ->when($this->status !== 'all', fn (Builder $q) => $q->where('status', $this->status))
            ->when($term !== '', fn (Builder $q) => $q->whereHas('customer', fn (Builder $c) => $c
                ->where('name', 'like', "%{$term}%")
                ->when($digits !== '', fn ($cc) => $cc->orWhere('phone', 'like', "%{$digits}%"))))
            ->orderByRaw("FIELD(status, 'active') DESC")
            ->orderBy($this->status === 'active' ? 'expires_at' : 'updated_at', $this->status === 'active' ? 'asc' : 'desc')
            ->paginate(20);

        $lines = [];
        foreach ($list as $reservation) {
            if ($reservation->status === ReservationStatus::Active) {
                $lines[$reservation->id] = $holds->linesForReservation($reservation);
            }
        }

        return view('livewire.reservations.reservation-index', [
            'reservations' => $list,
            'lines' => $lines,
            'statuses' => ReservationStatus::cases(),
            'activeCount' => Reservation::query()->active()->count(),
            'service' => $reservations,
        ]);
    }
}
