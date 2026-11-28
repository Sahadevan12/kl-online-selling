<?php

use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\SetType;
use App\Models\Ticket;
use App\Services\SettingsService;
use App\Services\TicketHoldService;
use Database\Seeders\SetTypeSeeder;

beforeEach(function () {
    $this->seed(SetTypeSeeder::class);
    $this->holds = app(TicketHoldService::class);
    $this->single = SetType::where('name', 'Single')->first();
    $this->full = SetType::where('name', 'Full set')->first();
    $this->half = SetType::where('name', 'Half set')->first();
    $this->draw = weeklyDraw();
    $this->anu = employee();
    $this->biju = employee();
});

function fullSet(App\Models\Draw $draw, string $number): Illuminate\Support\Collection
{
    return stockTickets($draw, array_map(fn ($s) => [$s, $number], $draw->series()));
}

test('holding a single marks it held by me with the configured expiry', function () {
    app(SettingsService::class)->set(['hold_minutes' => 7]);
    [$ticket] = stockTickets($this->draw, [['WA', '123456']]);

    $line = $this->holds->holdSingle($this->anu, $this->draw, $ticket, $this->single);

    $ticket->refresh();
    expect($ticket->status)->toBe(TicketStatus::Held)
        ->and($ticket->held_by)->toBe($this->anu->id)
        ->and($ticket->hold_set_type_id)->toBe($this->single->id)
        ->and((int) round(now()->diffInMinutes($ticket->hold_expires_at)))->toBe(7)
        ->and($line->count())->toBe(1)
        ->and($line->amount())->toBe('50.00');
});

test('concurrent hold conflict: a ticket held by one counter cannot be held by another', function () {
    [$ticket] = stockTickets($this->draw, [['WA', '123456']]);
    fullSet($this->draw, '654321');

    $this->holds->holdSingle($this->anu, $this->draw, $ticket, $this->single);

    expect(fn () => $this->holds->holdSingle($this->biju, $this->draw, $ticket->fresh(), $this->single))
        ->toThrow(BusinessRuleException::class, 'being sold by '.$this->anu->name);

    // Same for a set that contains a ticket someone else holds.
    $wb = Ticket::where(['number' => '654321', 'series' => 'WB'])->first();
    $this->holds->holdSingle($this->anu, $this->draw, $wb, $this->single);

    expect(fn () => $this->holds->holdSet($this->biju, $this->draw, $this->full, '654321'))
        ->toThrow(BusinessRuleException::class);

    expect(Ticket::where('held_by', $this->biju->id)->count())->toBe(0)
        ->and(Ticket::where('number', '654321')->where('status', 'available')->count())->toBe(11);
});

test('full-set availability rule: a set can be held only if every series is available', function () {
    fullSet($this->draw, '111111');
    Ticket::where(['number' => '111111', 'series' => 'WM'])->update(['status' => TicketStatus::Sold->value]);

    expect(fn () => $this->holds->holdSet($this->anu, $this->draw, $this->full, '111111'))
        ->toThrow(BusinessRuleException::class, 'WM 111111 is already sold');

    // Missing series in stock also blocks the set.
    stockTickets($this->draw, [['WA', '222222'], ['WB', '222222']]);
    expect(fn () => $this->holds->holdSet($this->anu, $this->draw, $this->full, '222222'))
        ->toThrow(BusinessRuleException::class, 'not in stock for series');

    // A half set only needs its own six series.
    $line = $this->holds->holdSet($this->anu, $this->draw, $this->half, '111111');
    expect($line->series)->toBe(['WA', 'WB', 'WC', 'WD', 'WE', 'WF'])
        ->and($line->amount())->toBe('300.00');
});

test('holding a full set holds every series as one line', function () {
    fullSet($this->draw, '333333');

    $line = $this->holds->holdSet($this->anu, $this->draw, $this->full, '333333');

    expect($line->count())->toBe(12)
        ->and($line->amount())->toBe('600.00')
        ->and(Ticket::where('hold_group', $line->group)->count())->toBe(12)
        ->and($this->holds->linesFor($this->anu))->toHaveCount(1);
});

test('deselecting releases the hold', function () {
    fullSet($this->draw, '444444');
    $line = $this->holds->holdSet($this->anu, $this->draw, $this->full, '444444');

    // Another user cannot release it.
    expect($this->holds->release($this->biju, $line->group))->toBe(0);

    expect($this->holds->release($this->anu, $line->group))->toBe(12)
        ->and(Ticket::where('number', '444444')->where('status', 'available')->whereNull('held_by')->whereNull('hold_group')->count())->toBe(12);
});

test('hold expiry release: the job returns expired holds to stock', function () {
    [$ticket] = stockTickets($this->draw, [['WA', '555555']]);
    $this->holds->holdSingle($this->anu, $this->draw, $ticket, $this->single);

    $this->travel(11)->minutes();
    $this->artisan('luckydesk:release-expired-holds')->assertSuccessful();

    $ticket->refresh();
    expect($ticket->status)->toBe(TicketStatus::Available)
        ->and($ticket->held_by)->toBeNull()
        ->and($this->holds->linesFor($this->anu))->toBeEmpty();
});

test('expired holds are free to pick even before the job runs (lazy check)', function () {
    [$ticket] = stockTickets($this->draw, [['WA', '666666']]);
    $this->holds->holdSingle($this->anu, $this->draw, $ticket, $this->single);

    $this->travel(11)->minutes();

    $line = $this->holds->holdSingle($this->biju, $this->draw, $ticket->fresh(), $this->single);

    expect($ticket->fresh()->held_by)->toBe($this->biju->id)
        ->and($line->count())->toBe(1);
});

test('extend restarts the timer for my active holds', function () {
    [$ticket] = stockTickets($this->draw, [['WA', '777777']]);
    $this->holds->holdSingle($this->anu, $this->draw, $ticket, $this->single);

    $this->travel(8)->minutes();
    $this->holds->extend($this->anu);

    expect((int) round(now()->diffInMinutes($ticket->fresh()->hold_expires_at)))->toBe(10);
});

test('tickets cannot be held once the draw is not on sale', function (array $state) {
    $draw = weeklyDraw($state + ['draw_number' => 'X-1']);
    [$ticket] = stockTickets($draw, [['WA', '888888']]);

    expect(fn () => $this->holds->holdSingle($this->anu, $draw, $ticket, $this->single))
        ->toThrow(BusinessRuleException::class, 'closed');
})->with([
    'draft' => [['status' => 'draft']],
    'closed' => [['status' => 'closed']],
    'past sale close' => [['sale_close_at' => now()->subMinute()]],
]);

test('one selection covers one draw', function () {
    [$a] = stockTickets($this->draw, [['WA', '121212']]);
    $other = weeklyDraw(['draw_number' => 'W-999']);
    [$b] = stockTickets($other, [['WA', '121212']]);

    $this->holds->holdSingle($this->anu, $this->draw, $a, $this->single);

    expect(fn () => $this->holds->holdSingle($this->anu, $other, $b, $this->single))
        ->toThrow(BusinessRuleException::class, 'Finish or clear');
});

test('closing a draw turns active holds into unsold and clears hold data', function () {
    fullSet($this->draw, '989898');
    $this->holds->holdSet($this->anu, $this->draw, $this->full, '989898');

    app(App\Services\UnsoldService::class)->closeDraw($this->draw);

    expect(Ticket::where('number', '989898')->where('status', 'unsold')->whereNull('hold_group')->count())->toBe(12)
        ->and($this->holds->linesFor($this->anu))->toBeEmpty();
});
