<?php

use App\Enums\DrawStatus;
use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Livewire\Draws\DrawIndex;
use App\Models\Draw;
use App\Models\Lottery;
use App\Services\DrawService;
use App\Services\UnsoldService;
use Livewire\Livewire;

test('draw close marks remaining available and held stock unsold, keeps sold', function () {
    $draw = weeklyDraw();
    stockTickets($draw, [['WA', '000001'], ['WA', '000002']]);
    stockTickets($draw, [['WB', '000001']], TicketStatus::Held);
    stockTickets($draw, [['WC', '000001']], TicketStatus::Sold)->first()->update(['sale_id' => blankSale($draw)->id]);
    stockTickets($draw, [['WD', '000001']], TicketStatus::Damaged);

    $count = app(UnsoldService::class)->closeDraw($draw, owner());

    $statuses = $draw->tickets()->pluck('status', 'series')->map->value->all();

    expect($count)->toBe(3)
        ->and($draw->fresh()->status)->toBe(DrawStatus::Closed)
        ->and($draw->fresh()->closed_at)->not->toBeNull()
        ->and($statuses)->toBe(['WA' => 'unsold', 'WB' => 'unsold', 'WC' => 'sold', 'WD' => 'damaged']);
});

test('scheduler command closes only draws past their sale close time', function () {
    $due = weeklyDraw(['draw_number' => 'W-1', 'draw_date' => today(), 'sale_close_at' => now()->subMinute()]);
    $future = weeklyDraw(['draw_number' => 'W-2']);
    stockTickets($due, [['WA', '111111']]);
    stockTickets($future, [['WA', '111111']]);

    $this->artisan('luckydesk:close-due-draws')->assertSuccessful();

    expect($due->fresh()->status)->toBe(DrawStatus::Closed)
        ->and($due->tickets()->first()->status)->toBe(TicketStatus::Unsold)
        ->and($future->fresh()->status)->toBe(DrawStatus::OnSale)
        ->and($future->tickets()->first()->status)->toBe(TicketStatus::Available);
});

test('a draw is sellable only while on sale and before sale close', function () {
    expect(weeklyDraw(['draw_number' => 'A-1'])->isSellable())->toBeTrue()
        ->and(weeklyDraw(['draw_number' => 'A-2', 'status' => 'draft'])->isSellable())->toBeFalse()
        ->and(weeklyDraw(['draw_number' => 'A-3', 'sale_close_at' => now()->subSecond()])->isSellable())->toBeFalse();
});

test('sale close time must be in the future and on or before the draw date', function () {
    $draw = weeklyDraw();
    $service = app(DrawService::class);

    expect(fn () => $service->changeSaleClose($draw, now()->subHour(), owner()))->toThrow(BusinessRuleException::class, 'future')
        ->and(fn () => $service->changeSaleClose($draw, $draw->draw_date->copy()->addDay()->setTime(10, 0), owner()))->toThrow(BusinessRuleException::class, 'before the draw date');

    $service->changeSaleClose($draw, $draw->draw_date->copy()->setTime(11, 30), owner());
    expect($draw->fresh()->sale_close_at->format('H:i'))->toBe('11:30');
});

test('owner creates a draw from the Draws screen with the lottery face price', function () {
    $lottery = Lottery::factory()->create(['code' => 'W', 'face_price' => 50]);
    Draw::factory()->for($lottery)->create(['draw_number' => 'W-811']);
    $date = now()->addDays(5)->toDateString();

    Livewire::actingAs(owner())->test(DrawIndex::class)
        ->call('create')
        ->set('lottery_id', (string) $lottery->id)
        ->assertSet('draw_number', 'W-812')
        ->assertSet('face_price', '50.00')
        ->set('draw_date', $date)
        ->assertSet('sale_close_at', $date.'T13:00')
        ->call('save')
        ->assertHasNoErrors();

    $draw = Draw::where('draw_number', 'W-812')->firstOrFail();
    expect($draw->status)->toBe(DrawStatus::OnSale)
        ->and((string) $draw->face_price)->toBe('50.00');
});

test('face price cannot change once tickets of the draw are sold', function () {
    $draw = weeklyDraw();
    stockTickets($draw, [['WA', '000001']], TicketStatus::Sold);

    expect(fn () => app(DrawService::class)->update($draw, [
        'lottery_id' => $draw->lottery_id,
        'draw_number' => $draw->draw_number,
        'draw_date' => $draw->draw_date->toDateString(),
        'sale_close_at' => $draw->sale_close_at->toDateTimeString(),
        'face_price' => '60.00',
    ], owner()))->toThrow(BusinessRuleException::class, 'face price');
});
