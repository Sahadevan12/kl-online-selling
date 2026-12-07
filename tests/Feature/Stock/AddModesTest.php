<?php

use App\Enums\StockEntryMethod;
use App\Livewire\Stock\StockEntry;
use App\Livewire\Stock\StockIndex;
use App\Models\SetType;
use App\Models\StockBatch;
use App\Models\Ticket;
use Database\Seeders\SetTypeSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(SetTypeSeeder::class);
    $this->draw = weeklyDraw(); // 12 series WA … WM, ₹50
});

test('the screen has Single, Full set, Range, Scan, Photos and Excel; Single first', function () {
    Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $this->draw])
        ->assertSet('tab', 'single')
        ->assertSeeInOrder(['Single', 'Full set', 'Range', 'Scan', 'Photos', 'Excel']);
});

test('old ?tab=type links still open the right form', function () {
    $this->actingAs(owner())->get(route('stock.add', ['draw' => $this->draw, 'tab' => 'type', 'mode' => 'range']))->assertOk()->assertSee('From number');
    $this->actingAs(owner())->get(route('stock.add', ['draw' => $this->draw, 'tab' => 'type']))->assertOk()->assertSee('Set type');
});

test('single tickets: duplicates are skipped and a summary shows added, skipped and total', function () {
    stockTickets($this->draw, [['WB', '222222']]);

    Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $this->draw])
        ->call('previewSingles', ['WA 111111', 'WB 222222', 'WC 333333'])
        ->assertSet('preview.valid_count', 2)
        ->assertSet('preview.error_count', 1)
        ->assertSee('WA 111111, WC 333333')
        ->call('confirm')
        ->assertSet('lastSaved.added', 2)
        ->assertSet('lastSaved.skipped', 1)
        ->assertSet('lastSaved.value', inr(100))
        ->assertSee('Duplicates skipped');

    expect(StockBatch::latest('id')->first()->method)->toBe(StockEntryMethod::Single);
});

test('full set: one number becomes a ticket in every series', function () {
    $full = SetType::where('name', 'Full set')->firstOrFail();

    Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $this->draw])
        ->set('tab', 'set')
        ->set('setTypeId', (string) $full->id)
        ->set('setNumbers', '123456')
        ->call('previewSet')
        ->assertSet('preview.valid_count', 12)
        ->assertSee('WA 123456, WB 123456')
        ->call('confirm');

    expect(Ticket::where('number', '123456')->count())->toBe(12);
});

test('full set box reads codes a barcode gun typed into it', function () {
    $full = SetType::where('name', 'Full set')->firstOrFail();

    Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $this->draw])
        ->set('tab', 'set')
        ->set('setTypeId', (string) $full->id)
        ->set('setNumbers', "WA 123456\nKR735WC654321\n111111 222222\nWA 123456")
        ->call('previewSet')
        ->assertSet('preview.valid_count', 48)   // 4 numbers × 12 series, repeat ignored
        ->assertSet('preview.error_count', 0);
});

test('full set: first and last ticket add every number in between in every series', function () {
    $full = SetType::where('name', 'Full set')->firstOrFail();

    Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $this->draw])
        ->set('tab', 'set')
        ->assertSee('First ticket')
        ->assertSee('Last ticket')
        ->call('previewSetRange', 'WA 991999', 'KR735WC991991', $full->id) // reversed + gun code
        ->assertSet('preview.valid_count', 108) // 9 numbers × 12 series
        ->call('confirm');

    expect(Ticket::where('number', '991991')->count())->toBe(12)
        ->and(Ticket::where('number', '991995')->count())->toBe(12);
});

test('full set: an empty last ticket means one number; bad input is refused', function () {
    $full = SetType::where('name', 'Full set')->firstOrFail();

    Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $this->draw])
        ->call('previewSetRange', '123456', '', $full->id)
        ->assertSet('preview.valid_count', 12);

    Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $this->draw])
        ->call('previewSetRange', 'WA 12', '', $full->id)
        ->assertDispatched('notify')
        ->assertSet('preview', []);

    Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $this->draw])
        ->call('previewSetRange', '100000', '102000', $full->id)
        ->assertDispatched('notify')
        ->assertSet('preview', []);
});

test('scan can add each scanned number as a full set', function () {
    $full = SetType::where('name', 'Full set')->firstOrFail();

    Livewire::actingAs(owner())->test(StockEntry::class, ['draw' => $this->draw])
        ->set('tab', 'scan')
        ->call('previewScan', ['WA 555555', 'WC-555555', 'WB 777777'], 'set', $full->id)
        ->assertSet('preview.valid_count', 24) // two numbers × 12 series
        ->call('confirm');

    expect(Ticket::where('number', '555555')->count())->toBe(12)
        ->and(Ticket::where('number', '777777')->count())->toBe(12);
});

test('stock list deletes one ticket or a whole set', function () {
    stockTickets($this->draw, [['WA', '123456'], ['WB', '123456'], ['WC', '123456'], ['WA', '999999']]);
    $one = Ticket::where('series', 'WA')->where('number', '999999')->firstOrFail();

    Livewire::actingAs(owner())->test(StockIndex::class, ['drawId' => $this->draw->id])
        ->set('drawId', $this->draw->id)
        ->assertSee('On-sale value')
        ->call('removeTicket', $one->id)
        ->call('removeSet', '123456');

    expect(Ticket::count())->toBe(0);
});

test('employees cannot delete stock', function () {
    [$t] = stockTickets($this->draw, [['WA', '123456']]);

    Livewire::actingAs(employee())->test(StockIndex::class)
        ->set('drawId', $this->draw->id)
        ->call('removeTicket', $t->id)
        ->assertForbidden();

    expect(Ticket::count())->toBe(1);
});
