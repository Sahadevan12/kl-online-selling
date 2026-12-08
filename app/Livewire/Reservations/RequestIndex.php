<?php

namespace App\Livewire\Reservations;

use App\Enums\CustomerRequestStatus;
use App\Enums\Permission;
use App\Exceptions\BusinessRuleException;
use App\Models\CustomerRequest;
use App\Models\Reservation;
use App\Services\CustomerRequestService;
use App\Services\ReservationService;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Requests customers sent from the shared stock link. Staff reserve or decline. */
#[Title('Customer requests')]
class RequestIndex extends Component
{
    use WithPagination;

    #[Url(except: 'new')]
    public string $status = 'new';

    /** After an action: WhatsApp link to send the customer. */
    public ?string $replyUrl = null;

    public ?string $replyLabel = null;

    public ?int $declineId = null;

    public string $declineNote = '';

    public function mount(): void
    {
        $this->authorize(Permission::ManageReservations->value);
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function reserve(int $id, CustomerRequestService $requests, ReservationService $reservations): void
    {
        $this->authorize(Permission::ManageReservations->value);
        $request = CustomerRequest::findOrFail($id);

        try {
            $reservation = $requests->reserve($request, auth()->user());
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', message: $e->getMessage(), type: 'error');

            return;
        }

        $this->replyUrl = $reservations->whatsappUrl($reservation);
        $this->replyLabel = "Reserved for {$request->name} until {$reservation->expires_at->format('h:i A')}. Send the confirmation:";
        $this->dispatch('notify', message: "Reserved {$reservation->ticket_count} ticket(s) for {$request->name}.");
    }

    public function openDecline(int $id): void
    {
        $this->declineId = $id;
        $this->declineNote = '';
    }

    public function decline(CustomerRequestService $requests): void
    {
        $this->authorize(Permission::ManageReservations->value);
        $request = CustomerRequest::findOrFail($this->declineId);
        $this->validate(['declineNote' => ['nullable', 'string', 'max:255']]);

        try {
            $requests->decline($request, auth()->user(), trim($this->declineNote) ?: null);
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', message: $e->getMessage(), type: 'error');

            return;
        }

        $this->declineId = null;
        $this->replyUrl = $requests->declineWhatsappUrl($request->fresh());
        $this->replyLabel = "Declined {$request->name}'s request. Let them know:";
    }

    public function dismissReply(): void
    {
        $this->replyUrl = null;
        $this->replyLabel = null;
    }

    public function render(CustomerRequestService $requests, ReservationService $reservations)
    {
        $requests->expireStale();
        $reservations->expireDue();

        $list = CustomerRequest::query()
            ->with(['draw:id,lottery_id,draw_number,draw_date,sale_close_at,face_price,status', 'draw.lottery', 'handler:id,name', 'reservation:id,status,expires_at'])
            ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
            ->orderByRaw("FIELD(status, 'new') DESC")
            ->latest()
            ->paginate(20);

        // Live availability for open requests.
        $availability = [];
        foreach ($list as $r) {
            if ($r->status !== CustomerRequestStatus::New) {
                continue;
            }
            try {
                $check = $requests->check($r->draw, array_map(fn ($l) => [
                    'set_type_id' => $l['set_type_id'], 'number' => $l['number'], 'series' => $l['series'][0] ?? null,
                ], $r->items), $r->id);
                $availability[$r->id] = $check['unavailable'];
            } catch (BusinessRuleException) {
                $availability[$r->id] = ['(no longer valid)'];
            }
        }

        return view('livewire.reservations.request-index', [
            'requests' => $list,
            'availability' => $availability,
            'statuses' => CustomerRequestStatus::cases(),
            'newCount' => CustomerRequest::query()->open()->count(),
        ]);
    }
}
