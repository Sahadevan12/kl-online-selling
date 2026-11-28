<?php

use App\Enums\TicketStatus;
use App\Livewire\Dashboard;
use App\Livewire\Reports\StaffPerformance;
use App\Livewire\Reports\UnsoldReport;
use App\Models\Sale;
use App\Models\SetType;
use App\Payments\CashPayment;
use App\Services\ReportService;
use App\Services\SaleService;
use App\Services\TicketHoldService;
use App\Services\UnsoldService;
use Database\Seeders\SetTypeSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(SetTypeSeeder::class);
    $this->reports = app(ReportService::class);
    $this->draw = weeklyDraw();
    $this->single = SetType::where('name', 'Single')->first();
    $this->anu = employee();
    $this->biju = employee();
});

/** Sell the given tickets as one sale by $seller. */
function sellTickets(App\Models\User $seller, App\Models\Draw $draw, array $tickets): Sale
{
    $holds = app(TicketHoldService::class);
    $single = SetType::where('name', 'Single')->first();
    foreach ($tickets as $t) {
        $holds->holdSingle($seller, $draw, $t, $single);
    }

    return app(SaleService::class)->completeSale($seller, ['phone' => '9847012345', 'name' => 'Ravi'], app(CashPayment::class), ['cashReceived' => '10000']);
}

test('today summary counts completed sales only', function () {
    $t = stockTickets($this->draw, [['WA', '000001'], ['WA', '000002'], ['WA', '000003']]);
    sellTickets($this->anu, $this->draw, [$t[0], $t[1]]);
    $cancelled = sellTickets($this->biju, $this->draw, [$t[2]]);
    app(SaleService::class)->cancel($cancelled, owner(), 'test');

    expect($this->reports->today())->toBe(['sales' => 1, 'tickets' => 2, 'amount' => '100.00'])
        ->and($this->reports->today($this->biju))->toBe(['sales' => 0, 'tickets' => 0, 'amount' => '0.00']);
});

test('live stock counts available and held with rupee value', function () {
    $t = stockTickets($this->draw, [['WA', '000001'], ['WA', '000002'], ['WA', '000003']]);
    app(TicketHoldService::class)->holdSingle($this->anu, $this->draw, $t[0], $this->single);

    expect($this->reports->liveStock())->toBe([
        'available' => 2, 'available_value' => '100.00', 'held' => 1, 'held_value' => '50.00', 'reserved' => 0,
    ]);

    // An expired hold counts as available again.
    $this->travel(11)->minutes();
    expect($this->reports->liveStock()['available'])->toBe(3);
});

test('daily sales are zero-filled for 7 days', function () {
    $t = stockTickets($this->draw, [['WA', '000001']]);
    $sale = sellTickets($this->anu, $this->draw, [$t[0]]);
    Sale::whereKey($sale->id)->update(['created_at' => today()->subDays(2)->setTime(10, 0)]);

    $days = $this->reports->dailySales(7);

    expect($days)->toHaveCount(7)
        ->and($days[4]['amount'])->toBe(50.0)
        ->and($days[4]['tickets'])->toBe(1)
        ->and($days[6]['label'])->toBe('Today')
        ->and(collect($days)->sum('amount'))->toBe(50.0);
});

test('unsold report groups closed-draw leftovers by draw and series with value', function () {
    $t = stockTickets($this->draw, [['WA', '000001'], ['WA', '000002'], ['WB', '000001'], ['WC', '000009']]);
    sellTickets($this->anu, $this->draw, [$t[3]]);
    app(UnsoldService::class)->closeDraw($this->draw);

    $groups = $this->reports->unsoldByDraw(today()->subDays(30), today()->addDays(30));

    expect($groups)->toHaveCount(1)
        ->and($groups[0]['series'])->toBe(['WA' => 2, 'WB' => 1])
        ->and($groups[0]['count'])->toBe(3)
        ->and($groups[0]['value'])->toBe('150.00');
});

test('unsold report page and Excel / PDF exports', function () {
    stockTickets($this->draw, [['WA', '012345'], ['WB', '000001']]);
    app(UnsoldService::class)->closeDraw($this->draw);
    $owner = owner();
    $q = ['from' => today()->subDays(30)->toDateString(), 'to' => today()->addDays(30)->toDateString()];

    Livewire::actingAs($owner)->test(UnsoldReport::class)
        ->set('from', $q['from'])->set('to', $q['to'])
        ->assertSee($this->draw->draw_number)
        ->assertSee('₹100.00');

    $this->actingAs($owner)->get(route('reports.unsold.excel', $q))->assertOk()->assertDownload();
    $pdf = $this->actingAs($owner)->get(route('reports.unsold.pdf', $q))->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf');
    $this->assertDatabaseHas('activity_logs', ['action' => 'report.unsold_exported']);
});

test('unsold Excel keeps leading zeros in the tickets sheet', function () {
    stockTickets($this->draw, [['WA', '012345']]);
    app(UnsoldService::class)->closeDraw($this->draw);

    $groups = $this->reports->unsoldByDraw(today()->subDays(30), today()->addDays(30));
    $path = 'unsold-test.xlsx';
    Maatwebsite\Excel\Facades\Excel::store(new App\Exports\UnsoldExport($groups, App\Support\ReportFilters::forUnsold(null, null)), $path, 'local');

    $sheet = PhpOffice\PhpSpreadsheet\IOFactory::load(storage_path('app/private/'.$path))->getSheetByName('Tickets');
    expect($sheet->getCell('D2')->getValue())->toBe('012345');
    @unlink(storage_path('app/private/'.$path));
});

test('staff performance shows sales and rupees per employee', function () {
    $t = stockTickets($this->draw, [['WA', '000001'], ['WA', '000002'], ['WA', '000003']]);
    sellTickets($this->anu, $this->draw, [$t[0], $t[1]]);
    sellTickets($this->biju, $this->draw, [$t[2]]);

    $rows = $this->reports->staffPerformance(today(), today())->keyBy(fn ($r) => $r['user']->id);

    expect($rows[$this->anu->id])->toMatchArray(['sales' => 1, 'tickets' => 2, 'amount' => '100.00'])
        ->and($rows[$this->biju->id])->toMatchArray(['sales' => 1, 'tickets' => 1, 'amount' => '50.00'])
        ->and($rows[$this->anu->id]['share'])->toBe(66.7);

    Livewire::actingAs(owner())->test(StaffPerformance::class)
        ->assertSee($this->anu->name)
        ->assertSee('₹100.00');
});

test('owner dashboard shows cards, draws, charts and staff table', function () {
    $t = stockTickets($this->draw, [['WA', '000001'], ['WA', '000002']]);
    sellTickets($this->anu, $this->draw, [$t[0]]);

    $this->actingAs(owner())->get('/dashboard')
        ->assertOk()
        ->assertSee("Today's sales", false)
        ->assertSee('Available stock')
        ->assertSee('Held at counters now')
        ->assertSee($this->draw->draw_number)
        ->assertSee("luckyChart('dailySales'", false)
        ->assertSee("luckyChart('soldUnsold'", false)
        ->assertSeeLivewire(StaffPerformance::class);
});

test('employee dashboard shows only their own sales', function () {
    $t = stockTickets($this->draw, [['WA', '000001'], ['WA', '000002']]);
    $mine = sellTickets($this->anu, $this->draw, [$t[0]]);
    $theirs = sellTickets($this->biju, $this->draw, [$t[1]]);

    Livewire::actingAs($this->anu)->test(Dashboard::class)
        ->assertSee('My sales today')
        ->assertSee($mine->invoice_no)
        ->assertDontSee($theirs->invoice_no)
        ->assertDontSee('Staff performance')
        ->assertDontSee('Available stock');
});

test('employees cannot open owner reports', function (string $uri) {
    $this->actingAs(employee())->get($uri)->assertForbidden();
})->with(['/reports/unsold', '/reports/unsold/excel', '/reports/unsold/pdf', '/reports/performance', '/sales']);

test('employee cannot load the staff performance component directly', function () {
    Livewire::actingAs(employee())->test(StaffPerformance::class)->assertForbidden();
});
