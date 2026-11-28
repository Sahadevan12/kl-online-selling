<?php

use App\Enums\TicketStatus;
use App\Livewire\Settings\EditSettings;
use App\Models\SetType;
use App\Services\SettingsService;
use App\Services\TicketHoldService;
use Database\Seeders\SetTypeSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(SetTypeSeeder::class);
    $this->settings = app(SettingsService::class);
    $this->draw = weeklyDraw(['draw_number' => 'W-812']);
});

function enableStockLink(): string
{
    $settings = app(SettingsService::class);
    $settings->set(['public_stock_enabled' => true]);

    return $settings->regeneratePublicStockToken();
}

function typeId(string $name): int
{
    return SetType::where('name', $name)->value('id');
}

test('the link is off by default and unknown tokens give 404', function () {
    $this->get('/stock-list/anything')->assertNotFound();

    $token = enableStockLink();
    $this->get('/stock-list/wrong-token')->assertNotFound();
    $this->get('/stock-list/'.$token)->assertOk();
});

test('category tabs: singles, half sets and full sets show only what is fully free', function () {
    $token = enableStockLink();

    stockTickets($this->draw, array_map(fn ($s) => [$s, '111111'], $this->draw->series()));   // full set
    stockTickets($this->draw, [['WA', '222222']]);
    stockTickets($this->draw, [['WA', '333333']], TicketStatus::Sold);
    [$held] = stockTickets($this->draw, [['WA', '444444']]);
    $anu = employee();
    app(TicketHoldService::class)->holdSingle($anu, $this->draw, $held, SetType::where('name', 'Single')->first());

    $this->get('/stock-list/'.$token)            // Single tab (first)
        ->assertOk()
        ->assertSee('Single')->assertSee('Half set')->assertSee('Full set')
        ->assertSee('222222')->assertSee('Series WA')
        ->assertDontSee('333333')                // sold
        ->assertDontSee('444444')                // being sold at the counter
        ->assertDontSee($anu->name)
        ->assertSee('noindex', false);

    $this->get('/stock-list/'.$token.'?type='.typeId('Full set'))
        ->assertSee('111111')->assertDontSee('222222');

    // Break the full set: it disappears from Full set, but its first 6 series still form a half set.
    \App\Models\Ticket::where(['number' => '111111', 'series' => 'WM'])->update(['status' => 'sold']);
    $this->get('/stock-list/'.$token.'?type='.typeId('Full set'))->assertDontSee('111111');
    $this->get('/stock-list/'.$token.'?type='.typeId('Half set'))->assertSee('111111');
});

test('customers can search by number or last digits', function () {
    $token = enableStockLink();
    stockTickets($this->draw, [['WA', '123456'], ['WB', '993456'], ['WC', '111111']]);

    $this->get('/stock-list/'.$token.'?q=3456')->assertSee('123456')->assertSee('993456')->assertDontSee('111111');
    $this->get('/stock-list/'.$token.'?q=993456')->assertSee('993456')->assertDontSee('123456');
});

test('the page offers no online payment', function () {
    $token = enableStockLink();
    stockTickets($this->draw, [['WA', '123456']]);

    $html = $this->get('/stock-list/'.$token)->getContent();

    expect($html)->not->toContain('upi://')
        ->and($html)->not->toContain('wire:')
        ->and($html)->toContain('no online payment');
});

test('owner turns the link on in Settings and can reset it', function () {
    $owner = owner();

    $component = Livewire::actingAs($owner)->test(EditSettings::class)
        ->set('public_stock_enabled', true)
        ->call('save')
        ->assertHasNoErrors();

    $settings = app(SettingsService::class);
    $settings->flush();
    $oldToken = $settings->get('public_stock_token');
    expect($oldToken)->not->toBe('');
    $component->assertSee('/stock-list/'.$oldToken);

    $component->call('regeneratePublicStockLink');
    $settings->flush();
    $newToken = $settings->get('public_stock_token');

    expect($newToken)->not->toBe($oldToken);
    $this->get('/stock-list/'.$oldToken)->assertNotFound();
    $this->get('/stock-list/'.$newToken)->assertOk();
});

test('staff see the WhatsApp share button only when the link is on', function () {
    $employee = employee();

    $this->actingAs($employee)->get('/dashboard')->assertDontSee('Share stock list');

    $token = enableStockLink();
    $this->actingAs($employee)->get('/dashboard')
        ->assertSee('Share stock list')
        ->assertSee('https://wa.me/?text=', false)
        ->assertSee(rawurlencode('/stock-list/'.$token), false);
});

test('turning the link off hides the page again', function () {
    $token = enableStockLink();
    $this->settings->set(['public_stock_enabled' => false]);

    $this->get('/stock-list/'.$token)->assertNotFound();
});
