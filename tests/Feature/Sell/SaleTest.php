<?php

use App\Enums\PaymentMethodType;
use App\Enums\SaleStatus;
use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Livewire\Sell\Checkout;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SetType;
use App\Models\Ticket;
use App\Payments\CashPayment;
use App\Payments\ManualUpiPayment;
use App\Services\SaleService;
use App\Services\SettingsService;
use App\Services\TicketHoldService;
use Database\Seeders\SetTypeSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(SetTypeSeeder::class);
    app(SettingsService::class)->set(['upi_id' => 'shop@okaxis', 'upi_payee_name' => 'Test Shop']);
    $this->holds = app(TicketHoldService::class);
    $this->sales = app(SaleService::class);
    $this->draw = weeklyDraw();
    $this->anu = employee();
    $this->single = SetType::where('name', 'Single')->first();
    $this->full = SetType::where('name', 'Full set')->first();
    $this->customer = ['phone' => '9847012345', 'name' => 'Ravi'];
});

function holdFullSetAndSingle($test): void
{
    stockTickets($test->draw, array_map(fn ($s) => [$s, '123456'], $test->draw->series()));
    [$single] = stockTickets($test->draw, [['WA', '654321']]);
    $test->holds->holdSet($test->anu, $test->draw, $test->full, '123456');
    $test->holds->holdSingle($test->anu, $test->draw, $single, $test->single);
}

test('sale marks tickets sold with items, payment and invoice number', function () {
    holdFullSetAndSingle($this);

    $sale = $this->sales->completeSale($this->anu, $this->customer, app(CashPayment::class), ['cashReceived' => '700']);

    expect($sale->invoice_no)->toBe('LD-'.now()->year.'-000001')
        ->and((string) $sale->total_amount)->toBe('650.00')
        ->and($sale->status)->toBe(SaleStatus::Completed)
        ->and($sale->items()->count())->toBe(13)
        ->and(Ticket::where('sale_id', $sale->id)->where('status', TicketStatus::Sold->value)->whereNull('held_by')->count())->toBe(13)
        ->and($this->holds->linesFor($this->anu))->toBeEmpty();

    $payment = Payment::first();
    expect($payment->method)->toBe(PaymentMethodType::Cash)
        ->and($payment->raw_payload)->toBe(['received' => '700.00', 'change' => '50.00']);

    // Receipt groups the full set as one line.
    expect($sale->receiptLines())->toHaveCount(2)
        ->and($sale->receiptLines()->firstWhere('is_set', true)['count'])->toBe(12);

    $this->assertDatabaseHas('activity_logs', ['action' => 'sale.completed', 'subject_id' => $sale->id]);
});

test('invoice numbers run in sequence', function () {
    [$a, $b] = stockTickets($this->draw, [['WA', '000001'], ['WA', '000002']]);

    $this->holds->holdSingle($this->anu, $this->draw, $a, $this->single);
    $first = $this->sales->completeSale($this->anu, $this->customer, app(CashPayment::class), ['cashReceived' => '50']);
    $this->holds->holdSingle($this->anu, $this->draw, $b, $this->single);
    $second = $this->sales->completeSale($this->anu, $this->customer, app(CashPayment::class), ['cashReceived' => '50']);

    expect($first->invoice_no)->toEndWith('-000001')->and($second->invoice_no)->toEndWith('-000002');
});

test('short cash is rejected and tickets stay held, not sold', function () {
    holdFullSetAndSingle($this);

    expect(fn () => $this->sales->completeSale($this->anu, $this->customer, app(CashPayment::class), ['cashReceived' => '600']))
        ->toThrow(BusinessRuleException::class, 'less than the bill');

    expect(Sale::count())->toBe(0)
        ->and(Ticket::where('status', 'held')->count())->toBe(13);
});

test('manual UPI stores the UTR and the same UTR cannot be reused', function () {
    [$a, $b] = stockTickets($this->draw, [['WA', '000001'], ['WA', '000002']]);
    $upi = app(ManualUpiPayment::class);

    $this->holds->holdSingle($this->anu, $this->draw, $a, $this->single);
    $sale = $this->sales->completeSale($this->anu, $this->customer, $upi, ['utr' => '123456789012']);

    expect($sale->payment_method)->toBe(PaymentMethodType::UpiManual)
        ->and(Payment::first()->reference)->toBe('123456789012');

    $this->holds->holdSingle($this->anu, $this->draw, $b, $this->single);
    Livewire::actingAs($this->anu)->test(Checkout::class)
        ->set('customerPhone', '9847012345')->set('customerName', 'Ravi')
        ->call('toPayment')
        ->set('method', 'upi_manual')
        ->set('utr', '123456789012')
        ->call('complete')
        ->assertHasErrors(['utr' => 'unique']);
});

test('upi QR intent carries the shop UPI id and exact amount', function () {
    $uri = app(ManualUpiPayment::class)->intentUri('650.00', 'W-812 tickets');

    expect($uri)->toStartWith('upi://pay?pa=shop@okaxis&pn=Test%20Shop&am=650.00&cu=INR');
});

test('tickets cannot be sold after sale close, even if held', function () {
    [$a] = stockTickets($this->draw, [['WA', '000001']]);
    $this->holds->holdSingle($this->anu, $this->draw, $a, $this->single);

    $this->draw->update(['sale_close_at' => now()->subMinute()]);

    expect(fn () => $this->sales->completeSale($this->anu, $this->customer, app(CashPayment::class), ['cashReceived' => '50']))
        ->toThrow(BusinessRuleException::class, 'closed');
    expect($a->fresh()->status)->not->toBe(TicketStatus::Sold);
});

test('expired hold cannot be sold', function () {
    [$a] = stockTickets($this->draw, [['WA', '000001']]);
    $this->holds->holdSingle($this->anu, $this->draw, $a, $this->single);
    $this->travel(11)->minutes();

    expect(fn () => $this->sales->completeSale($this->anu, $this->customer, app(CashPayment::class), ['cashReceived' => '50']))
        ->toThrow(BusinessRuleException::class, 'expired');
});

test('price always comes from the draw face value', function () {
    [$a] = stockTickets($this->draw, [['WA', '000001']]);
    $this->holds->holdSingle($this->anu, $this->draw, $a, $this->single);

    $sale = $this->sales->completeSale($this->anu, $this->customer, app(CashPayment::class), ['cashReceived' => '1000']);

    expect((string) $sale->items()->first()->price)->toBe('50.00')
        ->and((string) $sale->total_amount)->toBe('50.00');
});

test('returning customer is reused and updated by phone', function () {
    Customer::create(['phone' => '9847012345', 'name' => 'Old Name']);
    [$a] = stockTickets($this->draw, [['WA', '000001']]);
    $this->holds->holdSingle($this->anu, $this->draw, $a, $this->single);

    $this->sales->completeSale($this->anu, ['phone' => '9847012345', 'name' => 'Ravi K'], app(CashPayment::class), ['cashReceived' => '50']);

    expect(Customer::count())->toBe(1)->and(Customer::first()->name)->toBe('Ravi K');
});

test('cancellation restores stock and is logged (owner only, before sale close)', function () {
    holdFullSetAndSingle($this);
    $sale = $this->sales->completeSale($this->anu, $this->customer, app(CashPayment::class), ['cashReceived' => '650']);
    $owner = owner();

    expect($owner->can('cancel', $sale))->toBeTrue()
        ->and($this->anu->can('cancel', $sale))->toBeFalse();

    $this->sales->cancel($sale, $owner, 'Customer changed mind');

    expect($sale->fresh()->status)->toBe(SaleStatus::Cancelled)
        ->and($sale->fresh()->cancel_reason)->toBe('Customer changed mind')
        ->and(Ticket::where('status', 'available')->whereNull('sale_id')->count())->toBe(13);
    $this->assertDatabaseHas('activity_logs', ['action' => 'sale.cancelled', 'user_id' => $owner->id]);

    // Tickets that were once sold can't be removed as "entered by mistake".
    expect(Ticket::neverSold()->count())->toBe(0);
});

test('a sale cannot be cancelled after the draw sale close', function () {
    [$a] = stockTickets($this->draw, [['WA', '000001']]);
    $this->holds->holdSingle($this->anu, $this->draw, $a, $this->single);
    $sale = $this->sales->completeSale($this->anu, $this->customer, app(CashPayment::class), ['cashReceived' => '50']);

    $this->draw->update(['sale_close_at' => now()->subMinute()]);

    expect(owner()->can('cancel', $sale->fresh()))->toBeFalse()
        ->and(fn () => $this->sales->cancel($sale, owner(), 'Too late'))->toThrow(BusinessRuleException::class);
});
