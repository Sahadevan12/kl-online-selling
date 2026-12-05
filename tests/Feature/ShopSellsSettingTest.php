<?php

use App\Enums\DrawStatus;
use App\Enums\LotteryCategory;
use App\Livewire\Draws\DrawIndex;
use App\Livewire\Lotteries\LotteryIndex;
use App\Livewire\Sell\TicketPicker;
use App\Livewire\Settings\EditSettings;
use App\Livewire\Stock\StockWeek;
use App\Models\Draw;
use App\Models\Lottery;
use App\Services\SettingsService;
use App\Support\KeralaLotteries;
use Database\Seeders\SetTypeSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(SetTypeSeeder::class);

    $this->weekly = Lottery::factory()->create(['name' => 'Karunya', 'code' => 'KR']);
    $this->bumper = Lottery::factory()->create(['name' => 'Vishu Bumper', 'code' => 'VB', 'category' => LotteryCategory::Bumper, 'face_price' => 300]);

    $make = fn (Lottery $l, string $number) => Draw::create([
        'lottery_id' => $l->id, 'draw_number' => $number, 'draw_date' => now()->addDays(3)->toDateString(),
        'sale_close_at' => now()->addDays(3)->setTime(13, 0), 'face_price' => $l->face_price, 'status' => DrawStatus::OnSale,
    ]);
    $this->weeklyDraw = $make($this->weekly, 'KR-700');
    $this->bumperDraw = $make($this->bumper, 'BR-200');
});

function sells(string $mode): void
{
    app(SettingsService::class)->set(['sells' => $mode]);
}

test('owner picks what the shop sells in settings', function () {
    Livewire::actingAs(owner())->test(EditSettings::class)
        ->assertSee('What this shop sells')
        ->assertSet('sells', 'all')
        ->set('sells', 'bumper')
        ->call('save')
        ->assertHasNoErrors();

    expect(app(SettingsService::class)->get('sells'))->toBe('bumper');

    Livewire::actingAs(owner())->test(EditSettings::class)->set('sells', 'lotto')->call('save')->assertHasErrors('sells');
});

test('by default both weekly and bumper lotteries show', function () {
    Livewire::actingAs(owner())->test(LotteryIndex::class)->assertSee('Karunya')->assertSee('Vishu Bumper');
    Livewire::actingAs(owner())->test(DrawIndex::class)->assertSee('KR-700')->assertSee('BR-200');
});

test('a bumper-only shop sees only bumper lotteries and draws', function () {
    sells('bumper');

    Livewire::actingAs(owner())->test(LotteryIndex::class)->assertDontSee('Karunya')->assertSee('Vishu Bumper')->assertSee('Showing bumper only lotteries');
    Livewire::actingAs(owner())->test(DrawIndex::class)->assertDontSee('KR-700')->assertSee('BR-200');

    $lotteries = Livewire::actingAs(employee())->test(TicketPicker::class)->instance()->lotteries;
    expect($lotteries->pluck('name')->all())->toBe(['Vishu Bumper']);

    $days = collect(Livewire::actingAs(owner())->test(StockWeek::class)->instance()->days)->flatMap(fn ($d) => $d['entries']);
    expect($days->pluck('lottery.name')->unique()->values()->all())->toBe(['Vishu Bumper']);
});

test('a weekly-only shop does not show bumpers to customers', function () {
    sells('weekly');
    $settings = app(SettingsService::class);
    $settings->set(['public_stock_enabled' => true]);
    $token = $settings->regeneratePublicStockToken();
    stockTickets($this->weeklyDraw, [['WA', '123456']]);
    stockTickets($this->bumperDraw, [['WA', '654321']]);

    $this->withoutVite()->get("/stock-list/{$token}")
        ->assertOk()
        ->assertSee('Karunya')
        ->assertDontSee('Vishu Bumper');
});

test('Kerala lottery setup adds only the categories the shop sells', function () {
    Draw::query()->delete();
    Lottery::query()->delete();
    sells('weekly');

    KeralaLotteries::install();

    expect(Lottery::count())->toBe(7)
        ->and(Lottery::where('category', LotteryCategory::Bumper->value)->count())->toBe(0);
});
