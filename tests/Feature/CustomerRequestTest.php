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

test('a customer sends a request; it is stored and nothing is held', function () {
    sendRequest($this, [
        ['set_type_id' => $this->full->id, 'number' => '111111'],
        ['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA'],
    ])->assertRedirect()->assertSessionHas('request_sent');

    $request = CustomerRequest::firstOrFail();

    expect($request->status)->toBe(CustomerRequestStatus::New)
        ->and($request->phone)->toBe('9847012345')
        ->and($request->ticket_count)->toBe(13)
        ->and((string) $request->total_amount)->toBe('650.00')
        ->and(Ticket::where('status', '!=', 'available')->count())->toBe(0);   // holds nothing

    $this->assertDatabaseHas('activity_logs', ['action' => 'customer_request.created']);
});

test('taken tickets are rejected with a clear message', function () {
    Ticket::where(['number' => '222222'])->update(['status' => TicketStatus::Sold->value]);

    sendRequest($this, [['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA']])
        ->assertSessionHasErrors(['items' => 'Already taken: WA 222222. Please remove them and send again.']);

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
        ->and(app(TicketHoldService::class)->linesFor($anu))->toBeEmpty();
});

test('reserve fails cleanly when a ticket was sold meanwhile', function () {
    sendRequest($this, [['set_type_id' => $this->full->id, 'number' => '111111']]);
    Ticket::where(['number' => '111111', 'series' => 'WG'])->update(['status' => TicketStatus::Sold->value]);
    $anu = employee();

    Livewire::actingAs($anu)->test(RequestIndex::class)
        ->assertSee('Already taken')
        ->call('reserve', CustomerRequest::first()->id)
        ->assertDispatched('notify', type: 'error');

    expect(CustomerRequest::first()->status)->toBe(CustomerRequestStatus::New)
        ->and(Ticket::where('status', 'held')->count())->toBe(0);
});

test('decline records the reason and prepares a WhatsApp reply', function () {
    sendRequest($this, [['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA']]);

    Livewire::actingAs(employee())->test(RequestIndex::class)
        ->call('openDecline', CustomerRequest::first()->id)
        ->set('declineNote', 'Already sold')
        ->call('decline')
        ->assertSet('replyUrl', fn ($url) => str_contains(rawurldecode($url), 'Already sold'));

    expect(CustomerRequest::first()->status)->toBe(CustomerRequestStatus::Declined);
});

test('requests expire when the draw closes', function () {
    sendRequest($this, [['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA']]);
    $this->draw->update(['status' => 'closed']);

    Livewire::actingAs(employee())->test(RequestIndex::class);

    expect(CustomerRequest::first()->status)->toBe(CustomerRequestStatus::Expired);
});

test('staff see new requests on the dashboard; guests cannot open the requests screen', function () {
    sendRequest($this, [['set_type_id' => $this->single->id, 'number' => '222222', 'series' => 'WA']]);

    $this->actingAs(employee())->get('/dashboard')->assertSee('New request from customers');
    auth()->logout();
    $this->get('/requests')->assertRedirect('/login');
});
