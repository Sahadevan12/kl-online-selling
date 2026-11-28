<?php

namespace App\Livewire\Concerns;

use App\Exceptions\BusinessRuleException;
use App\Models\Draw;
use App\Models\GatewayPayment as GatewaySession;
use App\Models\Reservation;
use App\Payments\Youpi\YoupiGateway;
use App\Payments\CashPayment;
use App\Payments\Contracts\PaymentMethod;
use App\Payments\ManualUpiPayment;
use App\Payments\PaymentMethodRegistry;
use Livewire\Attributes\Computed;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Payment step shared by the counter checkout and reservation conversion.
 * The using component must provide #[Computed] total(): string and draw(): ?Draw.
 * View: livewire/sell/partials/payment-fields.blade.php
 */
trait TakesPayment
{
    public string $method = 'cash';

    public string $cashReceived = '';

    public string $utr = '';

    /** YouPI-PG session shown at the counter (upi_gateway method). */
    public string $gatewayPaymentId = '';

    abstract public function total(): string;

    abstract public function draw(): ?Draw;

    /**
     * Customer passed to the gateway, and the reservation being collected (if any).
     *
     * @return array{phone?: string, name?: string}
     */
    abstract protected function gatewayCustomer(): array;

    abstract protected function gatewayReservation(): ?Reservation;

    #[Computed]
    public function gateway(): ?GatewaySession
    {
        if ($this->gatewayPaymentId === '') {
            return null;
        }

        return GatewaySession::query()->where('payment_id', $this->gatewayPaymentId)->where('user_id', auth()->id())->first();
    }

    /** Open a YouPI checkout session for the current bill. */
    public function startGateway(YoupiGateway $gateway): void
    {
        if (! isset($this->methods['upi_gateway']) || ! $this->draw) {
            return;
        }

        if ($this->gateway && ! $this->gateway->sale_id) {
            $gateway->cancel($this->gateway);
        }

        try {
            $session = $gateway->start(auth()->user(), $this->draw, $this->total, $this->gatewayCustomer(), $this->gatewayReservation());
            $this->gatewayPaymentId = $session->payment_id;
        } catch (BusinessRuleException $e) {
            $this->gatewayPaymentId = '';
            $this->dispatch('notify', message: $e->getMessage(), type: 'error');
        }

        unset($this->gateway);
    }

    /** Polled by the gateway panel while waiting. */
    public function refreshGateway(YoupiGateway $gateway): void
    {
        if ($this->gateway) {
            $gateway->refresh($this->gateway);
            unset($this->gateway);
        }
    }

    public function cancelGateway(YoupiGateway $gateway): void
    {
        if ($this->gateway) {
            $gateway->cancel($this->gateway);
        }

        $this->gatewayPaymentId = '';
        unset($this->gateway);
    }

    protected function initPaymentMethod(): void
    {
        $this->method = array_key_first(app(PaymentMethodRegistry::class)->available()) ?? 'cash';
    }

    /** @return array<string, PaymentMethod> */
    #[Computed]
    public function methods(): array
    {
        return app(PaymentMethodRegistry::class)->available();
    }

    #[Computed]
    public function change(): ?string
    {
        return CashPayment::change($this->total, $this->cashReceived);
    }

    #[Computed]
    public function upiQr(): ?string
    {
        if ($this->method !== 'upi_manual' || ! isset($this->methods['upi_manual']) || ! $this->draw) {
            return null;
        }

        /** @var ManualUpiPayment $upi */
        $upi = $this->methods['upi_manual'];

        return (string) QrCode::format('svg')->size(220)->margin(1)->errorCorrection('M')
            ->generate($upi->intentUri($this->total, "{$this->draw->draw_number} lottery tickets"));
    }

    public function updatedMethod(): void
    {
        $this->resetValidation(['cashReceived', 'utr', 'method']);
    }

    /** Quick cash buttons. */
    public function setCash(string $value): void
    {
        $this->cashReceived = $value;
    }

    /**
     * Validate the chosen method's input.
     *
     * @return array{0: PaymentMethod, 1: array<string, mixed>}|null
     */
    protected function validatedPayment(PaymentMethodRegistry $registry): ?array
    {
        if (! isset($this->methods[$this->method])) {
            $this->addError('method', 'Choose a payment method.');

            return null;
        }

        $method = $registry->get($this->method);
        $input = $this->validate($method->rules($this->total), [
            'cashReceived.gte' => 'Cash received must be at least '.inr($this->total).'.',
            'utr.regex' => 'The UTR is the 12-digit number shown in the UPI app.',
            'utr.unique' => 'This UTR was already used for another sale.',
            'gatewayPaymentId.required' => 'Show the gateway QR to the customer first.',
        ]);

        // Server-side only: the gateway session must belong to this staff member.
        $input['userId'] = auth()->id();

        return [$method, $input];
    }
}
