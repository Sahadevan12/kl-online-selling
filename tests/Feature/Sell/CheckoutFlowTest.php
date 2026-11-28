<?php

use App\Livewire\Sales\SaleIndex;
use App\Livewire\Sales\SaleShow;
use App\Livewire\Sell\Checkout;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\SetType;
use App\Models\Ticket;
use App\Payments\CashPayment;
use App\Services\SaleService;
use App\Services\TicketHoldService;
use Database\Seeders\SetTypeSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(SetTypeSeeder::class);
    $this->draw = weeklyDraw();
    $this->anu = employee();
    $this->single = SetType::where('name', 'Single')->first();
    [$this->ticket] = stockTickets($this->draw, [['WA', '123456']]);
    app(TicketHoldService::class)->holdSingle($this->anu, $this->draw, $this->ticket, $this->single);
});

function sellOne($test, ?App\Models\User $seller = null): Sale
{
    return app(SaleService::class)->completeSale($seller ?? $test->anu, ['phone' => '9847012345', 'name' => 'Ravi'], app(CashPayment::class), ['cashReceived' => '50']);
}

test('cash checkout: customer step, change shown, sale completes and opens the receipt', function () {
    $component = Livewire::actingAs($this->anu)->test(Checkout::class)
        ->call('toCustomer')
        ->assertSet('step', 'customer')
        ->set('customerPhone', '98470 12345')
        ->assertSet('customerPhone', '9847012345')
        ->set('customerName', 'Ravi')
        ->call('toPayment')
        ->assertSet('step', 'payment')
        ->set('cashReceived', '100')
        ->assertSee('₹50.00')
        ->assertSee('Change to give back')
        ->call('complete')
        ->assertHasNoErrors();

    $sale = Sale::firstOrFail();
    $component->assertRedirect(route('sales.show', ['sale' => $sale->id, 'new' => 1]));
    expect($this->ticket->fresh()->sale_id)->toBe($sale->id);
});

test('customer phone must be a 10-digit Indian mobile', function () {
    Livewire::actingAs($this->anu)->test(Checkout::class)
        ->call('toCustomer')
        ->set('customerPhone', '12345')
        ->set('customerName', 'Ravi')
        ->call('toPayment')
        ->assertHasErrors('customerPhone')
        ->assertSet('step', 'customer');
});

test('existing phone number auto-fills the customer', function () {
    Customer::create(['phone' => '9847012345', 'name' => 'Ravi Kumar', 'notes' => 'Full sets']);

    Livewire::actingAs($this->anu)->test(Checkout::class)
        ->set('customerPhone', '9847012345')
        ->assertSet('customerName', 'Ravi Kumar')
        ->assertSet('customerNotes', 'Full sets')
        ->assertSet('returningCustomer', true);
});

test('cash less than the bill shows an error', function () {
    Livewire::actingAs($this->anu)->test(Checkout::class)
        ->set('customerPhone', '9847012345')->set('customerName', 'Ravi')
        ->call('toPayment')
        ->set('cashReceived', '40')
        ->call('complete')
        ->assertHasErrors('cashReceived');

    expect(Sale::count())->toBe(0);
});

test('abandoning the checkout releases the holds', function () {
    Livewire::actingAs($this->anu)->test(Checkout::class)
        ->call('abandon')
        ->assertRedirect(route('sell.index'));

    expect($this->ticket->fresh()->status->value)->toBe('available');
});

test('UPI tab shows a QR code for the bill', function () {
    app(App\Services\SettingsService::class)->set(['upi_id' => 'shop@okaxis']);

    Livewire::actingAs($this->anu)->test(Checkout::class)
        ->set('customerPhone', '9847012345')->set('customerName', 'Ravi')
        ->call('toPayment')
        ->set('method', 'upi_manual')
        ->assertSee('<svg', false)
        ->assertSee('shop@okaxis');
});

test('receipt pages render: screen, 80mm, A4 PDF, WhatsApp link', function () {
    $sale = sellOne($this);

    $this->actingAs($this->anu)->get(route('sales.show', $sale))->assertOk()->assertSee($sale->invoice_no)->assertSee('wa.me/919847012345');
    $this->actingAs($this->anu)->get(route('sales.receipt.thermal', $sale))->assertOk()->assertSee('123456')->assertSee('TOTAL');
    $this->actingAs($this->anu)->get(route('sales.receipt.pdf', $sale))->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('employees cannot open another employee\'s sale or the all-sales list', function () {
    $sale = sellOne($this);
    $biju = employee();

    $this->actingAs($biju)->get(route('sales.show', $sale))->assertForbidden();
    $this->actingAs($biju)->get(route('sales.receipt.pdf', $sale))->assertForbidden();
    $this->actingAs($biju)->get(route('sales.index'))->assertForbidden();

    Livewire::actingAs($biju)->test(SaleIndex::class)->assertDontSee($sale->invoice_no);
    Livewire::actingAs($this->anu)->test(SaleIndex::class)->assertSee($sale->invoice_no);
    $this->actingAs(owner())->get(route('sales.index'))->assertOk()->assertSee($sale->invoice_no);
});

test('owner cancels a sale from the receipt page; employee cannot', function () {
    $sale = sellOne($this);

    Livewire::actingAs($this->anu)->test(SaleShow::class, ['sale' => $sale])
        ->call('openCancel')
        ->assertForbidden();

    Livewire::actingAs(owner())->test(SaleShow::class, ['sale' => $sale])
        ->call('openCancel')
        ->set('cancelReason', 'Wrong tickets')
        ->call('cancelSale')
        ->assertHasNoErrors()
        ->assertSee('Cancelled');

    expect(Ticket::find($this->ticket->id)->status->value)->toBe('available');
});
