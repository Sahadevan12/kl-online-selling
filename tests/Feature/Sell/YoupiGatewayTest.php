<?php

use App\Enums\GatewayPaymentStatus;
use App\Enums\PaymentMethodType;
use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Livewire\Sell\Checkout;
use App\Models\GatewayPayment as GatewaySession;
use App\Models\Sale;
use App\Models\SetType;
use App\Payments\GatewayPayment;
use App\Payments\PaymentMethodRegistry;
use App\Payments\Youpi\YoupiGateway;
use App\Payments\Youpi\YoupiSignature;
use App\Services\SaleService;
use App\Services\TicketHoldService;
use App\Support\Receipt;
use Database\Seeders\SetTypeSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

const YOUPI_SECRET = 'test-webhook-secret';

beforeEach(function () {
    config([
        'luckydesk.youpi.enabled' => true,
        'luckydesk.youpi.base_url' => 'http://youpi.test',
        'luckydesk.youpi.merchant_id' => '00000000-0000-0000-0000-000000000001',
        'luckydesk.youpi.webhook_secret' => YOUPI_SECRET,
    ]);

    Http::fake([
        'youpi.test/api/v1/payments' => Http::response([
            'paymentId' => 'pay_123', 'orderId' => 'x', 'amount' => '50.00', 'status' => 'ACTIVE',
            'checkoutUrl' => 'http://youpi.test/checkout/pay_123',
        ], 201),
        // Status endpoint answers with whatever the test sets in $this->youpiStatus / $this->youpiLevel.
        'youpi.test/api/v1/payments/pay_123' => fn () => Http::response([
            'paymentId' => 'pay_123', 'status' => $this->youpiStatus ?? 'ACTIVE', 'amount' => '50.00', 'verificationLevel' => $this->youpiLevel ?? 0,
        ]),
        'youpi.test/api/v1/checkout/*' => Http::response(['success' => true, 'status' => 'CANCELLED']),
    ]);

    $this->seed(SetTypeSeeder::class);
    $this->draw = weeklyDraw();
    $this->anu = employee();
    [$this->ticket] = stockTickets($this->draw, [['WA', '123456']]);
    app(TicketHoldService::class)->holdSingle($this->anu, $this->draw, $this->ticket, SetType::where('name', 'Single')->first());
    $this->gateway = app(YoupiGateway::class);
});

/** POST a signed webhook like YouPI does (V2 timestamped signature). */
function youpiWebhook($test, array $payload, ?string $deliveryId = null, ?string $secret = null)
{
    $raw = json_encode($payload);
    $ts = (string) (int) floor(microtime(true) * 1000);

    return $test->call('POST', '/webhooks/youpi', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_GATEWAY_SIGNATURE' => YoupiSignature::sign($secret ?? YOUPI_SECRET, $raw),
        'HTTP_X_GATEWAY_SIGNATURE_V2' => YoupiSignature::sign($secret ?? YOUPI_SECRET, $ts.'.'.$raw),
        'HTTP_X_GATEWAY_TIMESTAMP' => $ts,
        'HTTP_X_GATEWAY_DELIVERY_ID' => $deliveryId ?? (string) Str::uuid(),
        'HTTP_X_GATEWAY_EVENT' => $payload['event'] ?? '',
    ], $raw);
}

function startSession($test): GatewaySession
{
    return $test->gateway->start($test->anu, $test->draw, '50.00', ['phone' => '9847012345', 'name' => 'Ravi']);
}

test('signature: V1, V2 with timestamp, optional prefix, stale and wrong signatures', function () {
    $raw = '{"event":"OBSERVED_SUCCESS"}';
    $now = (string) (int) floor(microtime(true) * 1000);
    $old = (string) ((int) $now - 3 * 3600 * 1000);

    expect(YoupiSignature::verify('s', $raw, YoupiSignature::sign('s', $raw)))->toBeTrue()
        ->and(YoupiSignature::verify('s', $raw, substr(YoupiSignature::sign('s', $raw), 7)))->toBeTrue()  // without "sha256="
        ->and(YoupiSignature::verify('s', $raw, null, YoupiSignature::sign('s', $now.'.'.$raw), $now))->toBeTrue()
        ->and(YoupiSignature::verify('s', $raw, null, YoupiSignature::sign('s', $old.'.'.$raw), $old))->toBeFalse()
        ->and(YoupiSignature::verify('s', $raw, YoupiSignature::sign('other', $raw)))->toBeFalse()
        ->and(YoupiSignature::verify('', $raw, YoupiSignature::sign('', $raw)))->toBeFalse();
});

test('gateway method is offered only when enabled and configured', function () {
    expect(app(PaymentMethodRegistry::class)->available())->toHaveKey('upi_gateway');

    config(['luckydesk.youpi.enabled' => false]);
    expect(app(PaymentMethodRegistry::class)->available())->not->toHaveKey('upi_gateway');
});

test('starting a session calls YouPI with rupee amount and merchant header', function () {
    $session = startSession($this);

    expect($session->payment_id)->toBe('pay_123')
        ->and($session->status)->toBe(GatewayPaymentStatus::Pending)
        ->and($session->checkout_url)->toBe('http://youpi.test/checkout/pay_123');

    Http::assertSent(fn (Request $r) => $r->url() === 'http://youpi.test/api/v1/payments'
        && $r['amount'] === '50.00'
        && $r['currency'] === 'INR'
        && $r['orderId'] === $session->order_id
        && $r->hasHeader('X-Merchant-Id', '00000000-0000-0000-0000-000000000001'));
});

test('signed OBSERVED_SUCCESS webhook marks the session observed with UTR; duplicates are ignored', function () {
    $session = startSession($this);
    $payload = ['event' => 'OBSERVED_SUCCESS', 'paymentId' => 'pay_123', 'orderId' => $session->order_id, 'amount' => '50.00', 'utr' => '412345678901', 'verificationLevel' => 1, 'settlementState' => 'NOT_RECONCILED', 'method' => 'UPI'];

    youpiWebhook($this, $payload, 'delivery-1')->assertOk()->assertJson(['received' => true]);

    $session->refresh();
    expect($session->status)->toBe(GatewayPaymentStatus::Observed)
        ->and($session->utr)->toBe('412345678901')
        ->and($session->verification_level)->toBe(1);

    youpiWebhook($this, ['event' => 'FAILED'] + $payload, 'delivery-1')->assertOk();   // same delivery id → ignored
    expect($session->fresh()->status)->toBe(GatewayPaymentStatus::Observed);
});

test('webhook with a bad signature is rejected', function () {
    startSession($this);

    youpiWebhook($this, ['event' => 'OBSERVED_SUCCESS', 'paymentId' => 'pay_123', 'amount' => '50.00'], null, 'wrong-secret')->assertStatus(401);

    expect(GatewaySession::first()->status)->toBe(GatewayPaymentStatus::Pending);
});

test('webhook is refused when the gateway is disabled', function () {
    config(['luckydesk.youpi.enabled' => false]);

    youpiWebhook($this, ['event' => 'OBSERVED_SUCCESS', 'paymentId' => 'pay_123'])->assertNotFound();
});

test('different amount from the gateway is flagged as mismatch and cannot complete', function () {
    startSession($this);
    youpiWebhook($this, ['event' => 'OBSERVED_SUCCESS', 'paymentId' => 'pay_123', 'amount' => '5.00', 'utr' => '1']);

    expect(GatewaySession::first()->status)->toBe(GatewayPaymentStatus::Mismatch)
        ->and(fn () => app(SaleService::class)->completeSale($this->anu, ['phone' => '9847012345', 'name' => 'Ravi'], app(GatewayPayment::class), ['gatewayPaymentId' => 'pay_123', 'userId' => $this->anu->id]))
        ->toThrow(BusinessRuleException::class);
});

test('staff can complete only after the gateway observed the payment; then it is linked once', function () {
    startSession($this);
    $input = ['gatewayPaymentId' => 'pay_123', 'userId' => $this->anu->id];
    $sales = app(SaleService::class);
    $customer = ['phone' => '9847012345', 'name' => 'Ravi'];

    expect(fn () => $sales->completeSale($this->anu, $customer, app(GatewayPayment::class), $input))
        ->toThrow(BusinessRuleException::class, 'has not seen this payment');
    expect($this->ticket->fresh()->status)->toBe(TicketStatus::Held);

    youpiWebhook($this, ['event' => 'OBSERVED_SUCCESS', 'paymentId' => 'pay_123', 'amount' => '50.00', 'utr' => '412345678901', 'verificationLevel' => 1]);

    $sale = $sales->completeSale($this->anu, $customer, app(GatewayPayment::class), $input);

    expect($sale->payment_method)->toBe(PaymentMethodType::UpiGateway)
        ->and($this->ticket->fresh()->status)->toBe(TicketStatus::Sold)
        ->and(GatewaySession::first()->sale_id)->toBe($sale->id)
        ->and((new Receipt($sale->fresh()))->paymentSummary())->toContain('UTR 412345678901')->toContain('not yet reconciled');

    // A later RECONCILED webhook updates the record; FAILED never downgrades it.
    youpiWebhook($this, ['event' => 'RECONCILED', 'paymentId' => 'pay_123', 'amount' => '50.00', 'settlementState' => 'RECONCILED']);
    youpiWebhook($this, ['event' => 'FAILED', 'paymentId' => 'pay_123', 'amount' => '50.00']);
    expect(GatewaySession::first()->status)->toBe(GatewayPaymentStatus::Reconciled)
        ->and((new Receipt($sale->fresh()))->paymentSummary())->toContain('· reconciled');

    // The same gateway payment can't pay for a second sale.
    [$t2] = stockTickets($this->draw, [['WB', '123456']]);
    app(TicketHoldService::class)->holdSingle($this->anu, $this->draw, $t2, SetType::where('name', 'Single')->first());
    expect(fn () => $sales->completeSale($this->anu, $customer, app(GatewayPayment::class), $input))
        ->toThrow(BusinessRuleException::class, 'already attached');
});

test('another staff member cannot use someone else\'s gateway session', function () {
    startSession($this);
    youpiWebhook($this, ['event' => 'OBSERVED_SUCCESS', 'paymentId' => 'pay_123', 'amount' => '50.00']);

    $result = app(GatewayPayment::class)->confirm('50.00', ['gatewayPaymentId' => 'pay_123', 'userId' => employee()->id]);

    expect($result->isPaid())->toBeFalse();
});

test('status polling picks up SUCCESS when webhooks cannot reach the shop', function () {
    $session = startSession($this);
    $this->youpiStatus = 'SUCCESS';
    $this->youpiLevel = 2;

    $this->gateway->refresh($session);

    expect($session->fresh()->status)->toBe(GatewayPaymentStatus::Observed)
        ->and($session->fresh()->verification_level)->toBe(2);
});

test('checkout screen: show gateway QR, wait, then staff completes after it is observed', function () {
    $component = Livewire::actingAs($this->anu)->test(Checkout::class)
        ->set('customerPhone', '9847012345')->set('customerName', 'Ravi')
        ->call('toPayment')
        ->set('method', 'upi_gateway')
        ->assertSee('Show gateway QR')
        ->call('startGateway')
        ->assertSet('gatewayPaymentId', 'pay_123')
        ->assertSee('http://youpi.test/checkout/pay_123', false)
        ->assertSee('Waiting for the customer to pay')
        ->call('complete')
        ->assertDispatched('notify', type: 'error');

    expect(Sale::count())->toBe(0);

    youpiWebhook($this, ['event' => 'OBSERVED_SUCCESS', 'paymentId' => 'pay_123', 'amount' => '50.00', 'utr' => '412345678901', 'verificationLevel' => 1]);

    $component->call('refreshGateway')
        ->assertSee('The gateway saw')
        ->call('complete')
        ->assertHasNoErrors();

    expect(Sale::count())->toBe(1);
});

test('abandoning checkout cancels the open gateway session', function () {
    Livewire::actingAs($this->anu)->test(Checkout::class)
        ->set('customerPhone', '9847012345')->set('customerName', 'Ravi')
        ->call('toPayment')
        ->set('method', 'upi_gateway')
        ->call('startGateway')
        ->call('abandon');

    expect(GatewaySession::first()->status)->toBe(GatewayPaymentStatus::Cancelled);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/api/v1/checkout/pay_123/cancel'));
});
