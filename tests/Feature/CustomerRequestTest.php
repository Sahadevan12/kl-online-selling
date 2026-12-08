<?php

use App\Enums\CustomerRequestStatus;
use App\Enums\ReservationStatus;
use App\Enums\TicketStatus;
use App\Livewire\Reservations\RequestIndex;
use App\Models\CustomerRequest;
use App\Models\SetType;
use App\Models\Ticket;
use App\Services\SettingsService;
use App\Services\TicketHoldService;
use Database\Seeders\SetTypeSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(SetTypeSeeder::class);
    $settings = app(SettingsService::class);
    $settings->set(['public_stock_enabled' => true]);
    $this->token = $settings->regeneratePublicStockToken();

    $this->draw = weeklyDraw(['draw_number' => 'W-812']);
    stockTickets($this->draw, array_map(fn ($s) => [$s, '111111'], $this->draw->series()));
    stockTickets($this->draw, [['WA', '222222'], ['WB', '333333']]);

    $this->single = SetType::where('name', 'Single')->first();
    $this->full = SetType::where('name', 'Full set')->first();
});

function sendRequest($test, array $items, array $overrides = [])
{
    return $test->post('/stock-list/'.$test->token.'/request', $overrides + [
        'draw' => $test->draw->id,
        'name' => 'Ravi',
        'phone' => '98470 12345',
        'items' => json_encode($items),
    ]);
}

test('a customer sends a request; it is stored and its tickets are kept for them at once', function () {
    sendRequest($this, [
        ['set_type_id' => $this->full->id, 'number' => '111111'],
        ['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA'],
    ])->assertRedirect()->assertSessionHas('request_sent');

    $request = CustomerRequest::firstOrFail();

    expect($request->status)->toBe(CustomerRequestStatus::New)
        ->and($request->phone)->toBe('9847012345')
        ->and($request->ticket_count)->toBe(13)
        ->and((string) $request->total_amount)->toBe('650.00')
        ->and(Ticket::where('customer_request_id', $request->id)->where('status', 'held')->count())->toBe(13)
        ->and(Ticket::where('status', 'available')->count())->toBe(1);   // only WB 333333 is left

    $this->assertDatabaseHas('activity_logs', ['action' => 'customer_request.created']);
});

test('taken tickets are rejected with a clear message', function () {
    Ticket::where(['number' => '222222'])->update(['status' => TicketStatus::Sold->value]);

    sendRequest($this, [['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA']])
        ->assertSessionHasErrors(['items' => 'Just booked by someone else: WA 222222. They are removed from your selection. Please pick other numbers.']);

    expect(CustomerRequest::count())->toBe(0);
});

test('a set can only be requested when every series is free', function () {
    Ticket::where(['number' => '111111', 'series' => 'WM'])->update(['status' => TicketStatus::Sold->value]);

    sendRequest($this, [['set_type_id' => $this->full->id, 'number' => '111111']])->assertSessionHasErrors('items');
});

test('phone must be a 10-digit Indian mobile, and bots are ignored', function () {
    sendRequest($this, [['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA']], ['phone' => '12345'])
        ->assertSessionHasErrors('phone');

    sendRequest($this, [['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA']], ['website' => 'spam'])
        ->assertRedirect();

    expect(CustomerRequest::count())->toBe(0);
});

test('requests are refused when the link is off', function () {
    app(SettingsService::class)->set(['public_stock_enabled' => false]);

    sendRequest($this, [['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA']])->assertNotFound();
});

test('staff reserve a request: tickets are held as a reservation and a WhatsApp confirmation is ready', function () {
    sendRequest($this, [
        ['set_type_id' => $this->full->id, 'number' => '111111'],
        ['set_type_id' => $this->single->id, 'number' => '333333', 'series' => 'WB'],
    ]);
    $request = CustomerRequest::firstOrFail();
    $anu = employee();

    Livewire::actingAs($anu)->test(RequestIndex::class)
        ->assertSee('Ravi')->assertSee('111111')
        ->call('reserve', $request->id)
        ->assertSet('replyUrl', fn ($url) => str_starts_with($url, 'https://wa.me/919847012345'));

    $request->refresh();
    expect($request->status)->toBe(CustomerRequestStatus::Reserved)
        ->and($request->reservation->status)->toBe(ReservationStatus::Active)
        ->and(Ticket::where('reservation_id', $request->reservation_id)->where('status', 'held')->count())->toBe(13)
        ->and(app(TicketHoldService::class)->linesFor($anu))->toBeEmpty()
        ->and(Ticket::whereNotNull('customer_request_id')->count())->toBe(0); // the booking's hold became the reservation
});

test('reserve fails cleanly when a ticket was sold meanwhile', function () {
    sendRequest($this, [['set_type_id' => $this->full->id, 'number' => '111111']]);
    Ticket::where(['number' => '111111', 'series' => 'WG'])->update(['status' => TicketStatus::Sold->value]);
    $anu = employee();

    Livewire::actingAs($anu)->test(RequestIndex::class)
        ->assertSee('Already taken')
        ->call('reserve', CustomerRequest::first()->id)
        ->assertDispatched('notify', type: 'error');

    // Nothing changed: the other 11 tickets are still kept for the customer, none for the staff member.
    expect(CustomerRequest::first()->status)->toBe(CustomerRequestStatus::New)
        ->and(Ticket::where('status', 'held')->whereNotNull('held_by')->count())->toBe(0)
        ->and(Ticket::where('customer_request_id', CustomerRequest::first()->id)->where('status', 'held')->count())->toBe(11);
});

test('decline records the reason and prepares a WhatsApp reply', function () {
    sendRequest($this, [['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA']]);

    Livewire::actingAs(employee())->test(RequestIndex::class)
        ->call('openDecline', CustomerRequest::first()->id)
        ->set('declineNote', 'Already sold')
        ->call('decline')
        ->assertSet('replyUrl', fn ($url) => str_contains(rawurldecode($url), 'Already sold'));

    expect(CustomerRequest::first()->status)->toBe(CustomerRequestStatus::Declined)
        ->and(Ticket::where(['series' => 'WA', 'number' => '222222'])->first()->status)->toBe(TicketStatus::Available); // back on sale
});

test('requests expire when the draw closes', function () {
    sendRequest($this, [['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA']]);
    $this->draw->update(['status' => 'closed']);

    Livewire::actingAs(employee())->test(RequestIndex::class);

    expect(CustomerRequest::first()->status)->toBe(CustomerRequestStatus::Expired)
        ->and(Ticket::whereNotNull('customer_request_id')->count())->toBe(0);
});

test('two customers pick the same ticket: the second is told at once and nothing is double booked', function () {
    $item = [['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA']];
    sendRequest($this, $item)->assertSessionHasNoErrors();

    $this->postJson('/stock-list/'.$this->token.'/request', [
        'draw' => $this->draw->id, 'name' => 'Meera', 'phone' => '9847099999', 'items' => json_encode($item),
    ])->assertStatus(422)
        ->assertJsonPath('taken', [$this->single->id.':222222:WA'])
        ->assertJsonPath('message', fn ($m) => str_contains($m, 'WA 222222'));

    expect(CustomerRequest::count())->toBe(1);
});

test('a booked ticket leaves the list for everyone, and the live check reports it', function () {
    sendRequest($this, [['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA']]);

    $this->get('/stock-list/'.$this->token.'?cat=single&draw='.$this->draw->id)
        ->assertOk()->assertDontSee('data-key="'.$this->single->id.':222222:WA"', false)->assertSee('333333');

    $keys = implode(',', [$this->single->id.':222222:WA', $this->single->id.':333333:WB', $this->full->id.':111111']);
    $this->getJson('/stock-list/'.$this->token.'/taken?draw='.$this->draw->id.'&k='.urlencode($keys))
        ->assertOk()->assertJsonPath('taken', [$this->single->id.':222222:WA']);
});

test('the counter cannot sell a ticket a customer has booked', function () {
    sendRequest($this, [['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA']]);
    $ticket = Ticket::where(['series' => 'WA', 'number' => '222222'])->first();

    expect(fn () => app(TicketHoldService::class)->holdSingle(employee(), $this->draw, $ticket, $this->single))
        ->toThrow(\App\Exceptions\BusinessRuleException::class, 'booked by a customer');
});

test('one phone can have at most 3 bookings waiting per draw', function () {
    stockTickets($this->draw, [['WC', '444444'], ['WD', '555555'], ['WE', '666666']]);
    foreach ([['WA', '222222'], ['WB', '333333'], ['WC', '444444']] as [$s, $n]) {
        sendRequest($this, [['set_type_id' => $this->single->id, 'number' => $n, 'series' => $s]])->assertSessionHasNoErrors();
    }

    sendRequest($this, [['set_type_id' => $this->single->id, 'number' => '555555', 'series' => 'WD']])
        ->assertSessionHasErrors('items');
    expect(CustomerRequest::count())->toBe(3);
});

test('staff see new requests on the dashboard; guests cannot open the requests screen', function () {
    sendRequest($this, [['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA']]);

    $this->actingAs(employee())->get('/dashboard')->assertSee('New request from customers');
    auth()->logout();
    $this->get('/requests')->assertRedirect('/login');
});
