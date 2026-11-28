<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function owner(): App\Models\User
{
    return App\Models\User::factory()->owner()->create();
}

function employee(): App\Models\User
{
    return App\Models\User::factory()->employee()->create();
}

/**
 * An on-sale weekly draw (12 series, ₹50) with sale close 3 days ahead.
 *
 * @param  array<string, mixed>  $drawState
 */
function weeklyDraw(array $drawState = []): App\Models\Draw
{
    $lottery = App\Models\Lottery::factory()->create(['series' => App\Models\Lottery::suggestSeries('W', 12)]);

    return App\Models\Draw::factory()->for($lottery)->create($drawState + ['face_price' => 50])->load('lottery');
}

/** A bare completed sale row, for tests that need a real sale_id. */
function blankSale(App\Models\Draw $draw): App\Models\Sale
{
    $customer = App\Models\Customer::firstOrCreate(['phone' => '9000000000'], ['name' => 'Test Customer']);

    return App\Models\Sale::create([
        'invoice_no' => 'T-'.Illuminate\Support\Str::random(8),
        'draw_id' => $draw->id,
        'customer_id' => $customer->id,
        'total_amount' => 0,
        'payment_method' => 'cash',
        'payment_status' => 'paid',
        'sold_by' => App\Models\User::factory()->create()->id,
        'status' => 'completed',
    ]);
}

/**
 * Add tickets straight to a draw (bypasses the import service).
 *
 * @param  list<array{0: string, 1: string}>  $pairs  [series, number]
 */
function stockTickets(App\Models\Draw $draw, array $pairs, App\Enums\TicketStatus $status = App\Enums\TicketStatus::Available): Illuminate\Support\Collection
{
    return collect($pairs)->map(fn (array $p) => App\Models\Ticket::create([
        'draw_id' => $draw->id,
        'series' => $p[0],
        'number' => $p[1],
        'status' => $status,
    ]));
}
