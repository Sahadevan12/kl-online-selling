<?php

use App\Models\CustomerRequest;
use App\Models\Draw;
use App\Models\Lottery;
use App\Models\SetType;
use App\Services\SettingsService;
use Database\Seeders\SetTypeSeeder;

beforeEach(function () {
    $this->seed(SetTypeSeeder::class);
    $settings = app(SettingsService::class);
    $settings->set([
        'public_stock_enabled' => true,
        'shop_name' => 'Kerala Lottery Center',
        'shop_whatsapp' => '9876543210',
        'shop_email' => 'shop@example.com',
        'shop_website' => 'https://www.example.in',
        'about_text' => 'Genuine tickets at the printed price.',
    ]);
    $this->token = $settings->regeneratePublicStockToken();

    $this->draw = weeklyDraw(['draw_number' => 'W-812']);
    $this->draw->lottery->update(['name' => 'Karunya', 'first_prize' => '₹1 Crore']);
    stockTickets($this->draw, array_map(fn ($s) => [$s, '111111'], $this->draw->series()));
    stockTickets($this->draw, [['WA', '222222']]);
});

test('header shows the shop details, about text and category cards at face value', function () {
    $this->get('/stock-list/'.$this->token)
        ->assertOk()
        ->assertSee('Kerala Lottery Center')
        ->assertSee('Authorised Lottery Booking')
        ->assertSee('+91 9876543210')
        ->assertSee('WhatsApp Booking')
        ->assertSee('shop@example.com')
        ->assertSee('www.example.in')
        ->assertSee('Genuine tickets at the printed price.')
        ->assertSee('Select Ticket Category')
        ->assertSeeInOrder(['Full Set', '₹600', 'Half Set', '₹300', 'Single', '₹50'])   // 12×50, 6×50, 1×50
        ->assertSee('Karunya')->assertSee('₹1 Crore')
        ->assertSee('Book Now on WhatsApp')
        ->assertSee('Your Selection')
        ->assertSeeInOrder(['Home', 'My Bookings', 'Support'])
        ->assertDontSee('Official results site');
});

test('the banner uploaded in Settings is shown at the top', function () {
    $this->get('/stock-list/'.$this->token)->assertDontSee('uploads/banner-');

    app(SettingsService::class)->set(['banner_path' => 'uploads/banner-test.webp']);

    $this->get('/stock-list/'.$this->token)->assertSee('uploads/banner-test.webp');
});

test('My Bookings shows a request only with its secret key', function () {
    $single = SetType::where('name', 'Single')->first();
    $response = $this->postJson('/stock-list/'.$this->token.'/request', [
        'draw' => $this->draw->id, 'name' => 'Ravi', 'phone' => '9847012345',
        'items' => json_encode([['set_type_id' => $single->id, 'number' => '222222', 'series' => 'WA']]),
    ])->assertOk();

    $id = $response->json('request');
    $key = $response->json('key');
    expect($key)->toMatch('/^[a-z0-9]{24}$/');

    $this->getJson("/stock-list/{$this->token}/bookings?r={$id}:{$key}")
        ->assertOk()
        ->assertJsonPath('bookings.0.id', $id)
        ->assertJsonPath('bookings.0.state', 'waiting')
        ->assertJsonPath('bookings.0.items.0', 'WA 222222')
        ->assertJsonMissingPath('bookings.0.phone');

    // Guessing the id without the key shows nothing.
    $this->getJson("/stock-list/{$this->token}/bookings?r={$id}:".str_repeat('a', 24))
        ->assertOk()->assertJsonCount(0, 'bookings');

    // Wrong shop link: not found.
    $this->getJson("/stock-list/wrong-token/bookings?r={$id}:{$key}")->assertNotFound();
});

test('My Bookings shows Reserved once staff reserve the request', function () {
    $single = SetType::where('name', 'Single')->first();
    $response = $this->postJson('/stock-list/'.$this->token.'/request', [
        'draw' => $this->draw->id, 'name' => 'Ravi', 'phone' => '9847012345',
        'items' => json_encode([['set_type_id' => $single->id, 'number' => '222222', 'series' => 'WA']]),
    ]);
    $request = CustomerRequest::findOrFail($response->json('request'));

    app(\App\Services\CustomerRequestService::class)->reserve($request, owner());

    $this->getJson("/stock-list/{$this->token}/bookings?r={$request->id}:{$response->json('key')}")
        ->assertJsonPath('bookings.0.state', 'reserved')
        ->assertJsonPath('bookings.0.label', 'Reserved');
});

test('full set is the first category and lists only complete sets', function () {
    $this->get('/stock-list/'.$this->token)
        ->assertSee('111111')
        ->assertDontSee('222222')
        ->assertSee('₹600 / set');
});

test('bumper category appears only when a bumper draw is on sale', function () {
    $this->get('/stock-list/'.$this->token)->assertDontSee('Bumper');

    $bumper = Lottery::factory()->bumper()->create(['name' => 'Christmas Bumper', 'face_price' => 400]);
    $draw = Draw::factory()->for($bumper)->create(['draw_number' => 'BR-1', 'face_price' => 400]);
    stockTickets($draw, [['XA', '555555']]);

    $this->get('/stock-list/'.$this->token.'?cat=bumper')
        ->assertSee('Christmas Bumper')
        ->assertSee('₹400')
        ->assertSee('555555');
});

test('Book on WhatsApp stores the request and returns a WhatsApp link to the shop', function () {
    $single = SetType::where('name', 'Single')->first();

    $response = $this->postJson('/stock-list/'.$this->token.'/request', [
        'draw' => $this->draw->id,
        'name' => 'Ravi',
        'phone' => '98470 12345',
        'items' => json_encode([['set_type_id' => $single->id, 'number' => '222222', 'series' => 'WA']]),
    ])->assertOk()->assertJson(['ok' => true]);

    $url = rawurldecode($response->json('whatsapp'));
    $request = CustomerRequest::firstOrFail();

    expect($url)->toStartWith('https://wa.me/919876543210?text=')
        ->toContain("request #{$request->id}")
        ->toContain('WA 222222')
        ->toContain('Name: Ravi')
        ->toContain("I'll pay and collect at the shop");
});

test('Book on WhatsApp returns a readable error as JSON', function () {
    $this->postJson('/stock-list/'.$this->token.'/request', [
        'draw' => $this->draw->id, 'name' => 'Ravi', 'phone' => '123', 'items' => '[]',
    ])->assertStatus(422)->assertJson(['ok' => false, 'message' => 'Enter your 10-digit WhatsApp number.']);
});
