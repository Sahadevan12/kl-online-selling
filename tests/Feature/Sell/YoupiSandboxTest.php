<?php

use App\Enums\GatewayPaymentStatus;
use App\Livewire\Sell\Checkout;
use App\Models\GatewayPayment as GatewaySession;
use App\Models\Sale;
use App\Models\SetType;
use App\Payments\Youpi\YoupiClient;
use App\Services\TicketHoldService;
use Database\Seeders\SetTypeSeeder;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'luckydesk.youpi.enabled' => true,
        'luckydesk.youpi.base_url' => 'sandbox',
        'luckydesk.youpi.webhook_secret' => 'sandbox-secret',
    ]);
    Http::preventStrayRequests();   // the sandbox must never call out

    $this->seed(SetTypeSeeder::class);
    $this->draw = weeklyDraw();
    $this->anu = employee();
    [$ticket] = stockTickets($this->draw, [['WA', '123456']]);
    app(TicketHoldService::class)->holdSingle($this->anu, $this->draw, $ticket, SetType::where('name', 'Single')->first());
});

function sandboxCheckout($test)
{
    return Livewire::actingAs($test->anu)->test(Checkout::class)
        ->set('customerPhone', '9847012345')->set('customerName', 'Ravi')
        ->call('toPayment')
        ->set('method', 'upi_gateway')
        ->call('startGateway');
}

test('sandbox opens a local fake checkout without any network call', function () {
    sandboxCheckout($this)->assertSee('/youpi-sandbox/checkout/sbx_', false);

    $session = GatewaySession::firstOrFail();
    expect($session->payment_id)->toStartWith('sbx_');

    $this->actingAs($this->anu)->get(route('youpi.sandbox.checkout', $session->payment_id))
        ->assertOk()->assertSee('SANDBOX')->assertSee('₹50.00')->assertSee('Paid (bank SMS seen)');
});

test('"Paid" button marks the session observed; staff can then complete the sale', function () {
    $component = sandboxCheckout($this);
    $session = GatewaySession::firstOrFail();

    $this->actingAs($this->anu)
        ->post(route('youpi.sandbox.simulate', $session->payment_id), ['event' => 'OBSERVED_SUCCESS'])
        ->assertRedirect()->assertSessionHas('sandbox_result', fn ($m) => str_contains($m, 'accepted'));

    expect($session->fresh()->status)->toBe(GatewayPaymentStatus::Observed)
        ->and($session->fresh()->utr)->toMatch('/^\d{12}$/');

    $component->call('refreshGateway')->assertSee('The gateway saw')->call('complete')->assertHasNoErrors();
    expect(Sale::count())->toBe(1);
});

test('wrong amount in the sandbox is flagged as a mismatch', function () {
    sandboxCheckout($this);
    $session = GatewaySession::firstOrFail();

    $this->actingAs($this->anu)->post(route('youpi.sandbox.simulate', $session->payment_id), ['event' => 'WRONG_AMOUNT']);

    expect($session->fresh()->status)->toBe(GatewayPaymentStatus::Mismatch);
});

test('sandbox is refused outside local/testing', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(app(YoupiClient::class)->isSandbox())->toBeFalse()
        ->and(app(YoupiClient::class)->isConfigured())->toBeFalse();
});
