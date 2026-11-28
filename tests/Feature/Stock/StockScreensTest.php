<?php

use App\Enums\TicketStatus;
use App\Livewire\Lotteries\LotteryIndex;
use App\Livewire\Stock\StockEntry;
use App\Livewire\Stock\StockIndex;
use App\Models\Lottery;
use App\Models\LotterySetSeries;
use App\Models\SetType;
use App\Models\Ticket;
use Database\Seeders\SetTypeSeeder;
use Livewire\Livewire;

test('owner previews and confirms a range entry on the add-stock screen', function () {
    $draw = weeklyDraw();

    Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $draw])
        ->set('rangeSeries', ['WA', 'WB'])
        ->set('rangeFrom', '000010')
        ->set('rangeTo', '000014')
        ->call('previewRange')
        ->assertSet('preview.valid_count', 10)
        ->assertNotSet('previewToken', null)
        ->call('confirm')
        ->assertSet('preview', []);

    expect(Ticket::where('draw_id', $draw->id)->count())->toBe(10);
});

test('changing the input after preview discards the preview', function () {
    $draw = weeklyDraw();

    Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $draw])
        ->set('rangeSeries', ['WA'])
        ->set('rangeFrom', '000010')
        ->set('rangeTo', '000014')
        ->call('previewRange')
        ->set('rangeTo', '000020')
        ->assertSet('previewToken', null)
        ->call('confirm');

    expect(Ticket::count())->toBe(0);
});

test('owner marks tickets damaged from the stock screen', function () {
    $draw = weeklyDraw();
    $tickets = stockTickets($draw, [['WA', '000001'], ['WA', '000002']]);

    Livewire::actingAs(owner())->test(StockIndex::class, ['drawId' => $draw->id])
        ->set('selected', $tickets->pluck('id')->all())
        ->call('openDamage')
        ->set('damageReason', 'Water damage')
        ->call('markDamaged')
        ->assertHasNoErrors();

    expect(Ticket::where('status', TicketStatus::Damaged->value)->count())->toBe(2);
});

test('employee cannot run stock actions even by calling them directly', function () {
    $draw = weeklyDraw();
    $tickets = stockTickets($draw, [['WA', '000001']]);

    Livewire::actingAs(employee())->test(StockIndex::class, ['drawId' => $draw->id])
        ->set('selected', $tickets->pluck('id')->all())
        ->call('remove')
        ->assertForbidden();

    expect(Ticket::count())->toBe(1);
});

test('stock search matches last digits and full numbers', function () {
    $draw = weeklyDraw();
    stockTickets($draw, [['WA', '123456'], ['WB', '993456'], ['WC', '111111']]);

    Livewire::actingAs(employee())->test(StockIndex::class, ['drawId' => $draw->id])
        ->set('search', '3456')
        ->assertSee('993456')->assertSee('123456')->assertDontSee('111111')
        ->set('search', '123456')
        ->assertSee('123456')->assertDontSee('993456');
});

test('owner saves a lottery with a custom half-set series choice', function () {
    $this->seed(SetTypeSeeder::class);
    $half = SetType::where('name', 'Half set')->first();

    Livewire::actingAs(owner())->test(LotteryIndex::class)
        ->call('create')
        ->set('name', 'Karunya')
        ->set('code', 'kr')
        ->set('category', 'weekly')
        ->set('face_price', '50')
        ->call('generateSeries')
        ->assertSet('seriesText', 'KA, KB, KC, KD, KE, KF, KG, KH, KJ, KK, KL, KM')
        ->set("partialSeries.{$half->id}", ['KA', 'KC', 'KE', 'KG', 'KJ', 'KL'])
        ->call('save')
        ->assertHasNoErrors();

    $lottery = Lottery::where('code', 'KR')->firstOrFail();
    expect($lottery->series)->toHaveCount(12)
        ->and(LotterySetSeries::where('lottery_id', $lottery->id)->value('series'))->toBe(['KA', 'KC', 'KE', 'KG', 'KJ', 'KL']);
});

test('half set selection must have exactly the set size', function () {
    $this->seed(SetTypeSeeder::class);
    $half = SetType::where('name', 'Half set')->first();

    Livewire::actingAs(owner())->test(LotteryIndex::class)
        ->call('create')
        ->set('name', 'Karunya')
        ->set('code', 'KR')
        ->set('seriesText', 'KA KB KC KD KE KF KG')
        ->set("partialSeries.{$half->id}", ['KA', 'KB'])
        ->call('save')
        ->assertHasErrors("partialSeries.{$half->id}");
});

test('series with stock cannot be removed from a lottery', function () {
    $draw = weeklyDraw();
    stockTickets($draw, [['WM', '000001']]);

    Livewire::actingAs(owner())->test(LotteryIndex::class)
        ->call('edit', $draw->lottery_id)
        ->set('seriesText', 'WA WB WC')
        ->call('save')
        ->assertHasErrors('seriesText');
});
