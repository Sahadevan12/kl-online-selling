<?php

use App\Enums\LotteryCategory;
use App\Livewire\Draws\DrawIndex;
use App\Livewire\Lotteries\LotteryIndex;
use App\Models\Lottery;
use App\Support\KeralaLotteries;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

test('owner adds all Kerala lotteries in one click, keeping existing ones', function () {
    Lottery::factory()->create(['name' => 'Karunya', 'code' => 'K', 'face_price' => 40]);

    Livewire::actingAs(owner())->test(LotteryIndex::class)
        ->assertSee('Add Kerala lotteries (12)')
        ->call('addKeralaLotteries')
        ->assertDontSee('Add Kerala lotteries');

    expect(Lottery::count())->toBe(13)
        ->and(Lottery::where('name', 'Karunya')->value('face_price'))->toBe('40.00'); // untouched

    $bt = Lottery::where('code', 'BT')->firstOrFail();
    expect($bt->name)->toBe('Bhagyathara')
        ->and($bt->scheduleLabel())->toBe('Every Monday')
        ->and(Lottery::where('code', 'SM')->value('draw_day'))->toBe(0)
        ->and(Lottery::where('code', 'XB')->firstOrFail()->scheduleLabel())->toBe('Draw in January')
        ->and(Lottery::where('category', LotteryCategory::Bumper->value)->count())->toBe(6);
});

test('the list has seven weekly lotteries, one per day, and six bumpers', function () {
    $all = collect(KeralaLotteries::all());

    expect($all->where('category', LotteryCategory::Weekly)->pluck('draw_day')->sort()->values()->all())->toBe([0, 1, 2, 3, 4, 5, 6])
        ->and($all->where('category', LotteryCategory::Bumper)->pluck('draw_month')->all())->toBe([1, 3, 5, 7, 9, 11])
        ->and($all->pluck('code')->unique())->toHaveCount(13);
});

test('employees cannot add the Kerala lotteries', function () {
    Livewire::actingAs(employee())->test(LotteryIndex::class)->assertForbidden();
});

test('draw day is saved from the lottery form', function () {
    Livewire::actingAs(owner())->test(LotteryIndex::class)
        ->call('create')
        ->set('name', 'Dhanalekshmi')->set('code', 'DL')->set('category', 'weekly')
        ->set('draw_day', '3')->set('face_price', '50')->set('seriesText', 'DA, DB')
        ->call('save')
        ->assertHasNoErrors();

    expect(Lottery::where('code', 'DL')->value('draw_day'))->toBe(3);
});

test('a new draw gets the next date on the lottery draw day', function () {
    Carbon::setTestNow('2026-12-03 10:00'); // Thursday
    $bt = Lottery::factory()->create(['code' => 'BT', 'draw_day' => 1]); // Monday
    $kn = Lottery::factory()->create(['code' => 'KN', 'draw_day' => 4]); // Thursday

    $form = Livewire::actingAs(owner())->test(DrawIndex::class)->call('create');

    $form->set('lottery_id', (string) $bt->id)
        ->assertSet('draw_date', '2026-12-07')
        ->assertSet('sale_close_at', '2026-12-07T13:00');

    // Today before 1 PM still counts; after 1 PM it moves to next week.
    expect($kn->nextDrawDate()->toDateString())->toBe('2026-12-03');
    Carbon::setTestNow('2026-12-03 14:00');
    expect($kn->nextDrawDate()->toDateString())->toBe('2026-12-10');
});
