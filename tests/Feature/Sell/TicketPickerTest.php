<?php

use App\Enums\TicketStatus;
use App\Livewire\Sell\Checkout;
use App\Livewire\Sell\TicketPicker;
use App\Models\SetType;
use App\Models\Ticket;
use App\Services\TicketHoldService;
use Database\Seeders\SetTypeSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(SetTypeSeeder::class);
    $this->draw = weeklyDraw();
    $this->single = SetType::where('name', 'Single')->first();
    $this->full = SetType::where('name', 'Full set')->first();
});

test('employees and the owner can open the sell screen', function () {
    $this->actingAs(employee())->get('/sell')->assertOk()->assertSee($this->draw->draw_number);
    $this->actingAs(owner())->get('/sell')->assertOk();
});

test('picker defaults to the first on-sale draw and single tickets', function () {
    stockTickets($this->draw, [['WA', '123456']]);

    Livewire::actingAs(employee())->test(TicketPicker::class)
        ->assertSet('drawId', $this->draw->id)
        ->assertSet('setTypeId', $this->single->id)
        ->assertSee('123456');
});

test('tapping a card holds it and tapping again releases it', function () {
    [$ticket] = stockTickets($this->draw, [['WA', '123456']]);
    $anu = employee();

    $picker = Livewire::actingAs($anu)->test(TicketPicker::class)
        ->call('toggleTicket', $ticket->id)
        ->assertSee('Selected')->assertSee('₹50.00');

    expect($ticket->fresh()->isHeldBy($anu))->toBeTrue();

    $picker->call('toggleTicket', $ticket->id);
    expect($ticket->fresh()->status)->toBe(TicketStatus::Available);
});

test('another counter sees my ticket as held and cannot take it', function () {
    [$ticket] = stockTickets($this->draw, [['WA', '123456']]);
    $anu = employee();
    $biju = employee();

    Livewire::actingAs($anu)->test(TicketPicker::class)->call('toggleTicket', $ticket->id);

    Livewire::actingAs($biju)->test(TicketPicker::class)
        ->assertSee($anu->name)
        ->call('toggleTicket', $ticket->id)
        ->assertDispatched('notify', type: 'error');

    expect($ticket->fresh()->held_by)->toBe($anu->id);
});

test('set view shows available series x/12 and blocks incomplete sets', function () {
    stockTickets($this->draw, array_map(fn ($s) => [$s, '111111'], $this->draw->series()));
    stockTickets($this->draw, array_map(fn ($s) => [$s, '222222'], $this->draw->series()));
    Ticket::where(['number' => '222222', 'series' => 'WC'])->update(['status' => TicketStatus::Sold->value]);
    $anu = employee();

    $picker = Livewire::actingAs($anu)->test(TicketPicker::class)
        ->call('selectSetType', $this->full->id)
        ->assertSee('12/12 series free')
        ->assertSee('11/12 series free')
        ->call('toggleSet', '222222');

    expect(Ticket::where('held_by', $anu->id)->count())->toBe(0);

    $picker->call('toggleSet', '111111');
    expect(Ticket::where('held_by', $anu->id)->count())->toBe(12);

    $picker->set('completeOnly', true)->assertDontSee('11/12 series free');
});

test('search by last digits and full number', function () {
    stockTickets($this->draw, [['WA', '123456'], ['WA', '993456'], ['WA', '111111']]);

    Livewire::actingAs(employee())->test(TicketPicker::class)
        ->set('search', '3456')
        ->assertSee('123456')->assertSee('993456')->assertDontSee('111111')
        ->set('search', '993456')
        ->assertSee('993456')->assertDontSee('123456');
});

test('large draws load in pages', function () {
    $rows = [];
    for ($i = 0; $i < 300; $i++) {
        $rows[] = ['draw_id' => $this->draw->id, 'series' => 'WA', 'number' => str_pad((string) $i, 6, '0', STR_PAD_LEFT), 'status' => 'available'];
    }
    Ticket::insert($rows);

    Livewire::actingAs(employee())->test(TicketPicker::class)
        ->assertSee('Showing 120 of 300')
        ->call('loadMore')
        ->assertSee('Showing 240 of 300');
});

test('continue opens the review step with the held selection', function () {
    [$ticket] = stockTickets($this->draw, [['WA', '123456']]);
    $anu = employee();

    Livewire::actingAs($anu)->test(TicketPicker::class)
        ->call('proceed')
        ->assertNoRedirect()
        ->call('toggleTicket', $ticket->id)
        ->call('proceed')
        ->assertRedirect(route('sell.checkout'));

    Livewire::actingAs($anu)->test(Checkout::class)->assertSee('123456')->assertSee('₹50.00');
});

test('review step sends you back when nothing is held', function () {
    Livewire::actingAs(employee())->test(Checkout::class)->assertRedirect(route('sell.index'));
});

test('picker releases expired holds when it refreshes', function () {
    [$ticket] = stockTickets($this->draw, [['WA', '123456']]);
    app(TicketHoldService::class)->holdSingle(employee(), $this->draw, $ticket, $this->single);

    $this->travel(11)->minutes();
    Livewire::actingAs(employee())->test(TicketPicker::class);

    expect($ticket->fresh()->status)->toBe(TicketStatus::Available);
});
