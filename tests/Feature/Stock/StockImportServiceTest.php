<?php

use App\Enums\StockEntryMethod;
use App\Exceptions\BusinessRuleException;
use App\Models\LotterySetSeries;
use App\Models\SetType;
use App\Models\Ticket;
use App\Services\StockImportService;
use Database\Seeders\SetTypeSeeder;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    $this->seed(SetTypeSeeder::class);
    $this->service = app(StockImportService::class);
    $this->draw = weeklyDraw();
    $this->owner = owner();
});

test('range entry previews every number in every selected series', function () {
    $preview = $this->service->previewRange($this->draw, ['WA', 'WB'], '000100', '000109');

    expect($preview->blockingError)->toBeNull()
        ->and($preview->validCount())->toBe(20)
        ->and($preview->valid[0])->toBe(['series' => 'WA', 'number' => '000100']);

    $batch = $this->service->commit($preview, $this->owner);

    expect($batch->ticket_count)->toBe(20)
        ->and(Ticket::where('draw_id', $this->draw->id)->count())->toBe(20);
    $this->assertDatabaseHas('activity_logs', ['action' => 'stock.added', 'subject_id' => $this->draw->id]);
});

test('range entry rejects bad input', function (array $series, string $from, string $to, string $message) {
    $preview = $this->service->previewRange($this->draw, $series, $from, $to);

    expect($preview->canCommit())->toBeFalse()
        ->and($preview->blockingError)->toContain($message);
})->with([
    'five digits' => [['WA'], '12345', '12350', '6-digit'],
    'reversed' => [['WA'], '000200', '000100', 'same as or after'],
    'no series' => [[], '000100', '000110', 'at least one series'],
    'too many' => [['WA', 'WB', 'WC'], '000000', '009999', 'at most'],
]);

test('validation catches duplicates, unknown series, wrong digits and repeats', function () {
    stockTickets($this->draw, [['WA', '123456']]);

    $preview = $this->service->validateRows($this->draw, [
        ['row' => 2, 'series' => 'WA', 'number' => '123456'],  // already in stock
        ['row' => 3, 'series' => 'ZZ', 'number' => '111111'],  // unknown series
        ['row' => 4, 'series' => 'WB', 'number' => '12345'],   // 5 digits
        ['row' => 5, 'series' => 'wb', 'number' => '222222'],  // ok (lower-case series)
        ['row' => 6, 'series' => 'WB', 'number' => '222222'],  // repeated in entry
    ], StockEntryMethod::Import);

    $reasons = collect($preview->errors)->pluck('reason', 'row')->all();

    expect($preview->valid)->toBe([['series' => 'WB', 'number' => '222222']])
        ->and($reasons)->toBe([
            3 => 'Unknown series for this lottery',
            4 => 'Number must be exactly 6 digits',
            6 => 'Repeated in this entry',
            2 => 'Already in stock',
        ]);
});

test('stock cannot be added to a closed draw or after sale close', function () {
    $closed = weeklyDraw(['draw_number' => 'W-1', 'status' => 'closed']);
    expect($this->service->previewRange($closed, ['WA'], '000001', '000002')->blockingError)->toContain('closed');

    $past = weeklyDraw(['draw_number' => 'W-2', 'sale_close_at' => now()->subMinute()]);
    expect($this->service->previewRange($past, ['WA'], '000001', '000002')->blockingError)->toContain('closed');
});

test('commit re-checks the draw: closing after preview blocks the save', function () {
    $preview = $this->service->previewRange($this->draw, ['WA'], '000001', '000005');

    $this->draw->update(['status' => 'closed']);

    expect(fn () => $this->service->commit($preview, $this->owner))->toThrow(BusinessRuleException::class);
    expect(Ticket::count())->toBe(0);
});

test('full set entry creates one ticket per series', function () {
    $full = SetType::where('name', 'Full set')->first();

    $preview = $this->service->previewSets($this->draw, $full, "123456\n654321");
    $this->service->commit($preview, $this->owner);

    expect(Ticket::where('number', '123456')->pluck('series')->sort()->values()->all())->toBe($this->draw->series())
        ->and(Ticket::count())->toBe(24);
});

test('half set defaults to the first 6 series, or the series the owner chose', function () {
    $half = SetType::where('name', 'Half set')->first();

    $default = $this->service->previewSets($this->draw, $half, ['111111']);
    expect(array_column($default->valid, 'series'))->toBe(['WA', 'WB', 'WC', 'WD', 'WE', 'WF']);

    LotterySetSeries::create(['lottery_id' => $this->draw->lottery_id, 'set_type_id' => $half->id, 'series' => ['WG', 'WH', 'WJ', 'WK', 'WL', 'WM']]);
    $this->draw->lottery->unsetRelation('setSeries');

    $chosen = $this->service->previewSets($this->draw->fresh('lottery'), $half, ['111111']);
    expect(array_column($chosen->valid, 'series'))->toBe(['WG', 'WH', 'WJ', 'WK', 'WL', 'WM']);
});

test('bumper set types cannot be used on weekly draws', function () {
    $bumperSet = SetType::where('name', 'Bumper set')->first();

    expect($this->service->previewSets($this->draw, $bumperSet, ['123456'])->blockingError)->toContain("can't be used");
});

test('csv import keeps leading zeros and reports bad rows', function () {
    $path = tempnam(sys_get_temp_dir(), 'stk').'.csv';
    file_put_contents($path, "series,number\nWA,012345\nWB,000001\nQQ,123456\nWC,1234567\nWD,ab1234\n");

    $preview = $this->service->previewImport($this->draw, $path, 'csv');

    expect($preview->valid)->toBe([
        ['series' => 'WA', 'number' => '012345'],
        ['series' => 'WB', 'number' => '000001'],
    ])->and(collect($preview->errors)->pluck('row')->all())->toBe([4, 5, 6])
        ->and($preview->warnings)->toBe([]);
});

test('short numbers from a csv saved by Excel are padded with a warning naming the rows', function () {
    $path = tempnam(sys_get_temp_dir(), 'stk').'.csv';
    file_put_contents($path, "series,number\nWA,12345\nWB,99\n");

    $preview = $this->service->previewImport($this->draw, $path, 'csv');

    expect(array_column($preview->valid, 'number'))->toBe(['012345', '000099'])
        ->and($preview->warnings[0])->toContain('row 2: 12345 → 012345')->toContain('row 3: 99 → 000099');
});

test('xlsx import pads numbers Excel stored without leading zeros', function () {
    $sheet = new Spreadsheet;
    $sheet->getActiveSheet()->fromArray([['series', 'number'], ['WA', 12345], ['WB', 654321]]);
    $path = tempnam(sys_get_temp_dir(), 'stk').'.xlsx';
    (new Xlsx($sheet))->save($path);

    $preview = $this->service->previewImport($this->draw, $path, 'xlsx');

    expect($preview->valid)->toBe([
        ['series' => 'WA', 'number' => '012345'],
        ['series' => 'WB', 'number' => '654321'],
    ])->and($preview->warnings)->toHaveCount(1);
});

test('import without the right headings is rejected', function () {
    $path = tempnam(sys_get_temp_dir(), 'stk').'.csv';
    file_put_contents($path, "foo,bar\nWA,123456\n");

    expect($this->service->previewImport($this->draw, $path, 'csv')->blockingError)->toContain('headings');
});
