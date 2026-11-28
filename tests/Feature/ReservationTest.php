<?php

use App\Enums\ReservationStatus;
use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Livewire\Reservations\ConvertReservation;
use App\Livewire\Reservations\ReservationIndex;
use App\Livewire\Sell\Checkout;
use App\Livewire\Sell\TicketPicker;
use App\Models\Reservation;
use App\Models\SetType;
use App\Models\Ticket;
use App\Payments\CashPayment;
use App\Services\ReservationService;
use App\Services\SaleService;
use App\Services\SettingsService;
use App\Services\TicketHoldService;
use App\Services\UnsoldService;
use Database\Seeders\SetTypeSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(SetTypeSeeder::class);
    app(SettingsService::class)->set(['reservation_hours' => 4]);
    $this->holds = app(TicketHoldService::class);
    $this->service = app(ReservationService::class);
    $this->draw = weeklyDraw();
    $this->anu = employee();
    $this->biju = employee();
    $this->single = SetType::where('name', 'Single')->first();
    $this->full = SetType::where('name', 'Full set')->first();
    $this->customer = ['phone' => '9847012345', 'name' => 'Ravi'];
});

function reserveSet($test): Reservation
{
    stockTickets($test->draw, array_map(fn ($s) => [$s, '123456'], $test->draw->series()));
    $test->holds->holdSet($test->anu, $test->draw, $test->full, '123456');

    return $test->service->createFromSelection($test->anu, $test->customer, 'Will come at 5');
}

test('reserving keeps tickets held until reservation_hours and clears the counter selection', function () {
    $reservation = reserveSet($this);

    expect($reservation->status)->toBe(ReservationStatus::Active)
        ->and($reservation->ticket_count)->toBe(12)
        ->and((string) $reservation->total_amount)->toBe('600.00')
        ->and((int) round(now()->diffInHours($reservation->expires_at)))->toBe(4)
        ->and(Ticket::where('reservation_id', $reservation->id)->where('status', 'held')->count())->toBe(12)
        ->and($this->holds->linesFor($this->anu))->toBeEmpty()           // not the seller's selection any more
        ->and($this->holds->linesForReservation($reservation))->toHaveCount(1);

    $this->assertDatabaseHas('activity_logs', ['action' => 'reservation.created', 'subject_id' => $reservation->id]);
});

test('reservation never lasts past the draw sale close', function () {
    $this->draw->update(['sale_close_at' => now()->addHour()]);
    $reservation = reserveSet($this);

    expect($reservation->expires_at->equalTo($this->draw->fresh()->sale_close_at))->toBeTrue();
});

test('reserved tickets cannot be picked or released by other counters, or by the creator', function () {
    $reservation = reserveSet($this);
    $ticket = Ticket::where('reservation_id', $reservation->id)->first();

    expect(fn () => $this->holds->holdSingle($this->biju, $this->draw, $ticket, $this->single))
        ->toThrow(BusinessRuleException::class, 'reserved for a phone customer');

    expect($this->holds->releaseAll($this->anu))->toBe(0)
        ->and($this->holds->releaseExpired())->toBe(0)
        ->and(Ticket::where('reservation_id', $reservation->id)->count())->toBe(12);
});

test('another staff member converts the reservation into a sale', function () {
    $reservation = reserveSet($this);

    $sale = app(SaleService::class)->completeSale($this->biju, $this->customer, app(CashPayment::class), ['cashReceived' => '600'], $reservation);

    expect($sale->sold_by)->toBe($this->biju->id)
        ->and($sale->items()->count())->toBe(12)
        ->and($reservation->fresh()->status)->toBe(ReservationStatus::Converted)
        ->and($reservation->fresh()->converted_sale_id)->toBe($sale->id)
        ->and(Ticket::where('sale_id', $sale->id)->where('status', 'sold')->whereNull('reservation_id')->count())->toBe(12);
});

test('reservations auto-expire via the scheduler and release their tickets', function () {
    $reservation = reserveSet($this);

    $this->travel(4)->hours();
    $this->travel(1)->minutes();
    $this->artisan('luckydesk:expire-reservations')->assertSuccessful();

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Expired)
        ->and(Ticket::where('number', '123456')->where('status', 'available')->whereNull('reservation_id')->count())->toBe(12);

    expect(fn () => app(SaleService::class)->completeSale($this->anu, $this->customer, app(CashPayment::class), ['cashReceived' => '600'], $reservation))
        ->toThrow(BusinessRuleException::class, 'no longer active');
});

test('an expired reservation\'s ticket can be picked again before the job runs', function () {
    $reservation = reserveSet($this);
    $ticket = Ticket::where('reservation_id', $reservation->id)->where('series', 'WA')->first();

    $this->travel(5)->hours();
    $this->holds->holdSingle($this->biju, $this->draw, $ticket->fresh(), $this->single);

    expect($ticket->fresh()->reservation_id)->toBeNull()
        ->and($ticket->fresh()->held_by)->toBe($this->biju->id);
});

test('cancelling a reservation puts its tickets back', function () {
    $reservation = reserveSet($this);

    $this->service->cancel($reservation, $this->anu);

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Cancelled)
        ->and(Ticket::where('number', '123456')->where('status', 'available')->count())->toBe(12);
});

test('closing the draw expires its reservations and marks the tickets unsold', function () {
    $reservation = reserveSet($this);

    app(UnsoldService::class)->closeDraw($this->draw);

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Expired)
        ->and(Ticket::where('number', '123456')->where('status', TicketStatus::Unsold->value)->whereNull('reservation_id')->count())->toBe(12);
});

test('reserve from checkout, then collect from the reservations screen', function () {
    [$ticket] = stockTickets($this->draw, [['WA', '000001']]);
    $this->holds->holdSingle($this->anu, $this->draw, $ticket, $this->single);

    Livewire::actingAs($this->anu)->test(Checkout::class)
        ->call('toCustomer', 'reserve')
        ->assertSet('mode', 'reserve')
        ->set('customerPhone', '9847012345')->set('customerName', 'Ravi')
        ->call('reserve')
        ->assertHasNoErrors();

    $reservation = Reservation::firstOrFail();

    Livewire::actingAs($this->biju)->test(ReservationIndex::class)
        ->assertSee('Ravi')->assertSee('000001')->assertSee('Customer is here');

    // The picker shows it as reserved to everyone.
    Livewire::actingAs($this->biju)->test(TicketPicker::class)->assertSee('Reserved');

    Livewire::actingAs($this->biju)->test(ConvertReservation::class, ['reservation' => $reservation])
        ->set('method', 'cash')
        ->set('cashReceived', '100')
        ->call('complete')
        ->assertHasNoErrors()
        ->assertRedirect();

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Converted)
        ->and($ticket->fresh()->status)->toBe(TicketStatus::Sold);
});

test('collect page sends you back when the reservation is no longer active', function () {
    $reservation = reserveSet($this);
    $this->service->cancel($reservation, $this->anu);

    Livewire::actingAs($this->anu)->test(ConvertReservation::class, ['reservation' => $reservation])
        ->assertRedirect(route('reservations.index'));
});

test('reservation WhatsApp link carries the customer phone and expiry', function () {
    $reservation = reserveSet($this);

    $url = $this->service->whatsappUrl($reservation);

    expect($url)->toStartWith('https://wa.me/919847012345?text=')
        ->and(rawurldecode($url))->toContain('Tickets reserved for Ravi')->toContain($reservation->expires_at->format('h:i A'));
});
