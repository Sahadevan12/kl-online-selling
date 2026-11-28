<?php

use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Ticket;
use App\Services\StockAdjustmentService;
use App\Services\StockImportService;

beforeEach(function () {
    $this->service = app(StockAdjustmentService::class);
    $this->draw = weeklyDraw();
    $this->owner = owner();
});

test('only available tickets can be marked damaged, and they can be restored', function () {
    [$a, $b] = stockTickets($this->draw, [['WA', '000001'], ['WA', '000002']]);
    $sold = stockTickets($this->draw, [['WA', '000003']], TicketStatus::Sold)->first();

    $count = $this->service->markDamaged($this->draw, [$a->id, $b->id, $sold->id], 'Torn', $this->owner);

    expect($count)->toBe(2)
        ->and($a->fresh()->status)->toBe(TicketStatus::Damaged)
        ->and($a->fresh()->note)->toBe('Torn')
        ->and($sold->fresh()->status)->toBe(TicketStatus::Sold);

    expect($this->service->restore($this->draw, [$a->id], $this->owner))->toBe(1)
        ->and($a->fresh()->status)->toBe(TicketStatus::Available);
});

test('remove deletes only never-sold available or damaged tickets', function () {
    [$a] = stockTickets($this->draw, [['WA', '000001']]);
    $sold = stockTickets($this->draw, [['WA', '000002']], TicketStatus::Sold)->first();
    $sold->update(['sale_id' => blankSale($this->draw)->id]);
    $held = stockTickets($this->draw, [['WA', '000003']], TicketStatus::Held)->first();

    $removed = $this->service->remove($this->draw, [$a->id, $sold->id, $held->id], $this->owner);

    expect($removed)->toBe(1)
        ->and(Ticket::find($a->id))->toBeNull()
        ->and(Ticket::find($sold->id))->not->toBeNull()
        ->and(Ticket::find($held->id))->not->toBeNull();
    $this->assertDatabaseHas('activity_logs', ['action' => 'stock.removed']);
});

test('nothing changes on a closed draw', function () {
    [$a] = stockTickets($this->draw, [['WA', '000001']]);
    $this->draw->update(['status' => 'closed']);

    expect(fn () => $this->service->remove($this->draw, [$a->id], $this->owner))->toThrow(BusinessRuleException::class);
});

test('undo batch removes that entry\'s unsold tickets but keeps sold ones', function () {
    $import = app(StockImportService::class);
    $batch = $import->commit($import->previewRange($this->draw, ['WA'], '000001', '000004'), $this->owner);

    Ticket::where('number', '000001')->update(['status' => TicketStatus::Sold->value, 'sale_id' => blankSale($this->draw)->id]);

    expect($this->service->undoBatch($batch, $this->owner))->toBe(3)
        ->and(Ticket::where('stock_batch_id', $batch->id)->count())->toBe(1)
        ->and($batch->fresh()->meta['undone_count'])->toBe(3);
});
